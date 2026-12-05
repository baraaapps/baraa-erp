<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use SQLite3;

/**
 * النسخ الاحتياطي والاستعادة (v1.11).
 *
 * المسار الأساسي المُتحقَّق: SQLite — نسخة بصيغة SQL dump يولّدها كود
 * التطبيق نفسه من المخطط والبيانات (بلا حزم خارجية)، فيعمل بالطريقة
 * نفسها على قاعدة ملف وعلى قاعدة ذاكرة. الاستعادة تقبل أيضًا ملف
 * ‎.sqlite‎ خام (نسخة من ملف القاعدة).
 *
 * المسار الموثَّق لـ MySQL (غير مُتحقَّق في بيئة التطوير الحالية):
 * إنشاء النسخة عبر `mysqldump --single-transaction`، والاستعادة بتنفيذ
 * ملف ‎.sql‎ عبر PDO — انظر README وspec.
 *
 * سجل النسخ يُشتق من ملفات القرص (storage/app/backups) مع ملف JSON
 * مصاحب لكل نسخة (المُنشئ والنوع والتاريخ)، فلا يضيع السجل نفسه عند
 * استعادة قاعدة بيانات قديمة.
 */
class BackupService
{
    /** كلمة التأكيد التي يجب كتابتها قبل الاستعادة. */
    public const CONFIRM_WORD = 'استعادة';

    /** جداول يجب أن توجد في أي نسخة صالحة. */
    public const REQUIRED_TABLES = ['users', 'accounts', 'products', 'customers', 'invoices', 'migrations'];

    /** البادئات المسموح بها في جُمل ملف ‎.sql‎ عند الاستعادة. */
    public const ALLOWED_STATEMENT_PREFIXES = [
        'PRAGMA ', 'BEGIN', 'COMMIT', 'CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ',
        'CREATE INDEX ', 'CREATE UNIQUE INDEX ', 'INSERT INTO ', 'REPLACE INTO ', 'SET ',
    ];

    public const TYPE_LABELS = [
        'manual' => 'يدوية (تنزيل)',
        'safety' => 'نسخة أمان قبل الاستعادة',
    ];

    public function directory(): string
    {
        return storage_path('app/backups');
    }

    public function tmpDirectory(): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.'tmp';
    }

    protected function ensureDirectory(): void
    {
        if (! is_dir($this->directory())) {
            mkdir($this->directory(), 0755, true);
        }
        if (! is_dir($this->tmpDirectory())) {
            mkdir($this->tmpDirectory(), 0755, true);
        }
    }

    public function isMysql(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }

    /**
     * إنشاء نسخة احتياطية جديدة وتسجيلها في السجل. يعيد المسار الكامل للملف.
     */
    public function createBackup(?User $user = null, string $type = 'manual'): string
    {
        $this->ensureDirectory();

        $stamp = now()->format('Y-m-d-His');
        $prefix = $type === 'safety' ? 'baraa-erp-safety' : 'baraa-erp-backup';
        $filename = $prefix.'-'.$stamp.'.sql';
        $path = $this->directory().DIRECTORY_SEPARATOR.$filename;

        // تجنّب الكتابة فوق ملف موجود إن أُنشئت نسختان في الثانية نفسها.
        $i = 1;
        while (file_exists($path)) {
            $filename = $prefix.'-'.$stamp.'-'.$i.'.sql';
            $path = $this->directory().DIRECTORY_SEPARATOR.$filename;
            $i++;
        }

        if ($this->isMysql()) {
            $this->dumpMysql($path);
        } else {
            file_put_contents($path, $this->generateSqlDump());
        }

        $this->writeSidecar($path, $user, $type);

        return $path;
    }

    /** توليد SQL dump من المخطط والبيانات (SQLite). */
    public function generateSqlDump(): string
    {
        $pdo = DB::connection()->getPdo();
        $lines = [];
        $lines[] = '-- Baraa ERP database backup';
        $lines[] = '-- generated: '.now()->toDateTimeString().' (driver: sqlite)';
        $lines[] = 'PRAGMA foreign_keys=OFF;';
        $lines[] = 'BEGIN TRANSACTION;';

        $tables = $this->orderedTables();
        foreach ($tables as $table) {
            $create = DB::selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
                [$table]
            );
            if ($create && $create->sql) {
                $lines[] = $create->sql.';';
            }

            $columns = Schema::getColumnListing($table);
            if ($columns === []) {
                continue;
            }
            $colList = implode(', ', array_map(fn ($c) => '"'.$c.'"', $columns));
            foreach (DB::table($table)->orderBy($columns[0])->cursor() as $row) {
                $values = [];
                foreach ($columns as $column) {
                    $values[] = $this->quoteValue($pdo, $row->{$column});
                }
                $lines[] = 'INSERT INTO "'.$table.'" ('.$colList.') VALUES ('.implode(', ', $values).');';
            }
        }

        // الفهارس (عدا الفهارس التلقائية للمفاتيح الفريدة — يعيد إنشاءها CREATE TABLE).
        $indexes = DB::select(
            "SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%'"
        );
        foreach ($indexes as $index) {
            $lines[] = $index->sql.';';
        }

        $lines[] = 'COMMIT;';
        $lines[] = 'PRAGMA foreign_keys=ON;';

        return implode("\n", $lines)."\n";
    }

    /** جداول قاعدة SQLite الحالية (عدا جداول النظام الداخلية). */
    public function sqliteTables(?string $database = null): array
    {
        $rows = DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        );

        return array_map(fn ($r) => $r->name, $rows);
    }

    /**
     * ترتيب طوبولوجي للجداول: الآباء قبل الأبناء (حسب المفاتيح الخارجية).
     * ضروري لأن `PRAGMA foreign_keys=OFF` لا يعمل داخل معاملة مفتوحة
     * (كما في اختبارات PHPUnit) فيبقى فحص المفاتيح مفعّلًا أثناء
     * الاستعادة: الإدخال يجب أن يسبق فيه الأب الصفوف التابعة له،
     * والإسقاط يعكس الترتيب (الأبناء أولًا).
     */
    public function orderedTables(): array
    {
        $tables = $this->sqliteTables();
        $parents = [];
        foreach ($tables as $table) {
            $refs = DB::select('PRAGMA foreign_key_list("'.$table.'")');
            $parents[$table] = array_values(array_unique(array_map(
                fn ($r) => $r->table,
                array_filter($refs, fn ($r) => in_array($r->table, $tables, true))
            )));
        }
        $ordered = [];
        $remaining = $tables;
        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $i => $table) {
                if (array_diff($parents[$table], $ordered) === []) {
                    $ordered[] = $table;
                    unset($remaining[$i]);
                    $progress = true;
                }
            }
            if (! $progress) {
                // دورة مفاتيح (غير موجودة في مخططنا) — ألحق الباقي أبجديًا.
                $rest = array_values($remaining);
                sort($rest);
                $ordered = array_merge($ordered, $rest);
                break;
            }
        }

        return $ordered;
    }

    protected function quoteValue(\PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $pdo->quote((string) $value);
    }

    /** نسخة MySQL عبر mysqldump (مسار موثَّق؛ غير مُتحقَّق في بيئة التطوير). */
    protected function dumpMysql(string $path): void
    {
        $config = config('database.connections.mysql');
        $binary = trim((string) shell_exec('command -v mysqldump'));
        if ($binary === '') {
            throw new RuntimeException('أداة mysqldump غير متوفرة على الخادم — لا يمكن إنشاء نسخة MySQL.');
        }
        $command = escapeshellarg($binary)
            .' --single-transaction --routines --triggers'
            .' -h '.escapeshellarg((string) ($config['host'] ?? '127.0.0.1'))
            .' -P '.escapeshellarg((string) ($config['port'] ?? '3306'))
            .' -u '.escapeshellarg((string) $config['username'])
            .' --password='.escapeshellarg((string) $config['password'])
            .' '.escapeshellarg((string) $config['database'])
            .' > '.escapeshellarg($path);
        exec($command, $output, $code);
        if ($code !== 0 || ! file_exists($path) || filesize($path) === 0) {
            @unlink($path);
            throw new RuntimeException('فشل إنشاء نسخة MySQL (mysqldump أعاد رمز '.$code.').');
        }
    }

    protected function writeSidecar(string $path, ?User $user, string $type): void
    {
        $meta = [
            'filename' => basename($path),
            'type' => $type,
            'created_by_id' => $user?->id,
            'created_by_name' => $user?->name,
            'created_at' => now()->toDateTimeString(),
            'size' => filesize($path),
        ];
        file_put_contents($path.'.meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /** سجل النسخ الاحتياطية من القرص (الأحدث أولًا). */
    public function listBackups(): array
    {
        $this->ensureDirectory();
        $items = [];
        foreach (glob($this->directory().DIRECTORY_SEPARATOR.'baraa-erp-*.sql') ?: [] as $path) {
            $metaPath = $path.'.meta.json';
            $meta = file_exists($metaPath)
                ? (json_decode((string) file_get_contents($metaPath), true) ?: [])
                : [];
            $items[] = [
                'filename' => basename($path),
                'type' => $meta['type'] ?? (str_contains(basename($path), '-safety-') ? 'safety' : 'manual'),
                'type_label' => self::TYPE_LABELS[$meta['type'] ?? 'manual'] ?? 'يدوية (تنزيل)',
                'created_by_name' => $meta['created_by_name'] ?? '—',
                'created_at' => $meta['created_at'] ?? date('Y-m-d H:i:s', filemtime($path)),
                'size' => filesize($path),
                'size_human' => $this->humanSize(filesize($path)),
            ];
        }
        usort($items, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));

        return $items;
    }

    public function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' بايت';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' ك.ب';
        }

        return round($bytes / (1024 * 1024), 2).' م.ب';
    }

    public function backupPath(string $filename): ?string
    {
        // منع اجتياز المسار: اسم ملف فقط وبالنمط المتوقع.
        if (! preg_match('/^baraa-erp-(backup|safety)-[0-9\-]+\.sql$/', $filename)) {
            return null;
        }
        $path = $this->directory().DIRECTORY_SEPARATOR.$filename;

        return file_exists($path) ? $path : null;
    }

    // ------------------------------------------------------------------
    // التحقق من الملفات
    // ------------------------------------------------------------------

    /** التحقق من ملف ‎.sql‎: يعيد ['ok'=>bool, 'error'=>?string, 'tables'=>[], 'inserts'=>int]. */
    public function validateSqlDump(string $path): array
    {
        if (! file_exists($path)) {
            return ['ok' => false, 'error' => 'ملف النسخة غير موجود.', 'tables' => [], 'inserts' => 0];
        }
        if (filesize($path) === 0) {
            return ['ok' => false, 'error' => 'ملف النسخة فارغ.', 'tables' => [], 'inserts' => 0];
        }
        $content = (string) file_get_contents($path);
        if (str_contains($content, "SQLite format 3")) {
            return ['ok' => false, 'error' => 'هذا ملف قاعدة SQLite خام وليس ملف SQL — أعد رفعه بامتداد ‎.sqlite‎.', 'tables' => [], 'inserts' => 0];
        }

        $tables = [];
        if (preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?["`]?([A-Za-z0-9_]+)["`]?/i', $content, $m)) {
            $tables = array_values(array_unique($m[1]));
        }
        foreach (self::REQUIRED_TABLES as $required) {
            if (! in_array($required, $tables, true)) {
                return ['ok' => false, 'error' => 'ملف SQL غير صالح: الجدول المطلوب «'.$required.'» غير موجود في النسخة.', 'tables' => $tables, 'inserts' => 0];
            }
        }

        try {
            $statements = $this->splitSqlStatements($content);
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'tables' => $tables, 'inserts' => 0];
        }
        $inserts = 0;
        foreach ($statements as $statement) {
            if (str_starts_with(strtoupper($statement), 'INSERT INTO ')) {
                $inserts++;
            }
        }

        return ['ok' => true, 'error' => null, 'tables' => $tables, 'inserts' => $inserts];
    }

    /** التحقق من ملف ‎.sqlite‎ خام عبر فتحه للقراءة فقط. */
    public function validateSqliteFile(string $path): array
    {
        if (! file_exists($path)) {
            return ['ok' => false, 'error' => 'ملف النسخة غير موجود.', 'tables' => [], 'inserts' => 0];
        }
        if (filesize($path) === 0) {
            return ['ok' => false, 'error' => 'ملف النسخة فارغ.', 'tables' => [], 'inserts' => 0];
        }
        $header = (string) file_get_contents($path, false, null, 0, 16);
        if ($header !== "SQLite format 3\0") {
            return ['ok' => false, 'error' => 'الملف ليس قاعدة بيانات SQLite صالحة (الترويسة غير مطابقة).', 'tables' => [], 'inserts' => 0];
        }
        try {
            $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
            $result = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
            $tables = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $tables[] = $row['name'];
            }
            $rows = 0;
            foreach ($tables as $table) {
                $count = $db->querySingle('SELECT COUNT(*) FROM "'.$table.'"');
                $rows += (int) $count;
            }
            $db->close();
        } catch (\Throwable) {
            return ['ok' => false, 'error' => 'تعذّرت قراءة ملف SQLite — الملف تالف على الأرجح.', 'tables' => [], 'inserts' => 0];
        }
        foreach (self::REQUIRED_TABLES as $required) {
            if (! in_array($required, $tables, true)) {
                return ['ok' => false, 'error' => 'ملف SQLite غير صالح: الجدول المطلوب «'.$required.'» غير موجود في النسخة.', 'tables' => $tables, 'inserts' => 0];
            }
        }

        return ['ok' => true, 'error' => null, 'tables' => $tables, 'inserts' => $rows];
    }

    /**
     * فحص ملف مرفوع وحفظه مؤقتًا لشاشة التأكيد.
     * يعيد ['token'=>..., 'kind'=>..., 'filename'=>..., 'size'=>..., 'tables'=>..., 'inserts'=>...]
     * ويرمي InvalidArgumentException برسالة عربية عند أي مشكلة.
     */
    public function inspectUpload(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('تعذّر رفع الملف — حاول مرة أخرى.');
        }
        if ($file->getSize() === 0) {
            throw new InvalidArgumentException('الملف المرفوع فارغ.');
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['sql', 'sqlite'], true)) {
            throw new InvalidArgumentException('صيغة الملف غير مدعومة — ارفع ملف نسخة احتياطية بامتداد ‎.sql‎ أو ‎.sqlite‎ فقط.');
        }

        // الحجم والاسم الأصلي يُقرآن قبل النقل: بعد move() يختفي المسار
        // الأصلي فيفشل getSize() عليه.
        $size = $file->getSize();
        $originalName = $file->getClientOriginalName();

        $this->ensureDirectory();
        $token = bin2hex(random_bytes(16)).'.'.$extension;
        $tmpPath = $this->tmpDirectory().DIRECTORY_SEPARATOR.$token;
        $file->move($this->tmpDirectory(), $token);

        $check = $extension === 'sql'
            ? $this->validateSqlDump($tmpPath)
            : $this->validateSqliteFile($tmpPath);
        if (! $check['ok']) {
            @unlink($tmpPath);
            throw new InvalidArgumentException($check['error']);
        }

        return [
            'token' => $token,
            'kind' => $extension,
            'filename' => $originalName,
            'size' => $size,
            'size_human' => $this->humanSize($size),
            'tables' => $check['tables'],
            'inserts' => $check['inserts'],
        ];
    }

    public function tmpPathForToken(string $token): ?string
    {
        if (! preg_match('/^[a-f0-9]{32}\.(sql|sqlite)$/', $token)) {
            return null;
        }
        $path = $this->tmpDirectory().DIRECTORY_SEPARATOR.$token;

        return file_exists($path) ? $path : null;
    }

    // ------------------------------------------------------------------
    // الاستعادة
    // ------------------------------------------------------------------

    /**
     * الاستعادة من ملف سبق فحصه. تُنشئ نسخة أمان من القاعدة الحالية
     * أولًا دائمًا، ثم تطبّق النسخة. تعيد اسم ملف نسخة الأمان.
     */
    public function restore(string $path, string $kind, ?User $user = null): string
    {
        $safetyPath = $this->createBackup($user, 'safety');

        try {
            if ($kind === 'sqlite') {
                $this->restoreSqlite($path);
            } else {
                $this->restoreSql($path);
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('فشلت الاستعادة: '.$e->getMessage().' — نسخة الأمان محفوظة باسم '.basename($safetyPath).'.', 0, $e);
        }

        return basename($safetyPath);
    }

    /** استعادة ملف ‎.sql‎: إسقاط الجداول الحالية ثم تنفيذ جُمل النسخة. */
    public function restoreSql(string $path): void
    {
        $check = $this->validateSqlDump($path);
        if (! $check['ok']) {
            throw new InvalidArgumentException($check['error']);
        }
        $this->restoreSqlContent((string) file_get_contents($path));
    }

    /** تنفيذ محتوى SQL dump بعد إسقاط الجداول الحالية (الأبناء أولًا). */
    public function restoreSqlContent(string $sql): void
    {
        $statements = $this->splitSqlStatements($sql);
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys=OFF');

        foreach (array_reverse($this->orderedTables()) as $table) {
            $pdo->exec('DROP TABLE IF EXISTS "'.$table.'"');
        }
        foreach ($statements as $statement) {
            $upper = strtoupper($statement);
            if ($upper === 'BEGIN TRANSACTION' || $upper === 'BEGIN' || $upper === 'COMMIT') {
                continue; // ننفّذ خارج معاملة صريحة لتجنّب التعارض مع PDO
            }
            $pdo->exec($statement);
        }
        $pdo->exec('PRAGMA foreign_keys=ON');
    }

    /**
     * استعادة ملف ‎.sqlite‎ خام: يُحوَّل إلى SQL dump في الذاكرة ثم
     * يُستعاد بالمسار نفسه — فيعمل داخل معاملة مفتوحة وعلى قاعدة
     * ملف أو ذاكرة دون ATTACH أو استبدال ملفات.
     */
    public function restoreSqlite(string $path): void
    {
        $check = $this->validateSqliteFile($path);
        if (! $check['ok']) {
            throw new InvalidArgumentException($check['error']);
        }
        $this->restoreSqlContent($this->dumpFromSqliteFile($path));
        $this->verifyRestored();
    }

    /** توليد SQL dump من ملف SQLite خام (يُقرأ للقراءة فقط). */
    public function dumpFromSqliteFile(string $path): string
    {
        $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
        $lines = [];
        $lines[] = '-- Baraa ERP database backup (converted from SQLite file)';
        $lines[] = 'PRAGMA foreign_keys=OFF;';
        $lines[] = 'BEGIN TRANSACTION;';
        $result = $db->query(
            "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        );
        $tables = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $tables[$row['name']] = $row['sql'];
        }
        foreach ($tables as $table => $createSql) {
            $lines[] = $createSql.';';
            $colsResult = $db->query('PRAGMA table_info("'.$table.'")');
            $columns = [];
            while ($col = $colsResult->fetchArray(SQLITE3_ASSOC)) {
                $columns[] = $col['name'];
            }
            if ($columns === []) {
                continue;
            }
            $colList = implode(', ', array_map(fn ($c) => '"'.$c.'"', $columns));
            $rows = $db->query('SELECT * FROM "'.$table.'" ORDER BY "'.$columns[0].'"');
            while ($row = $rows->fetchArray(SQLITE3_ASSOC)) {
                $values = array_map(fn ($v) => $this->quoteSqliteValue($v), array_values($row));
                $lines[] = 'INSERT INTO "'.$table.'" ('.$colList.') VALUES ('.implode(', ', $values).');';
            }
        }
        $indexes = $db->query(
            "SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%'"
        );
        while ($index = $indexes->fetchArray(SQLITE3_ASSOC)) {
            $lines[] = $index['sql'].';';
        }
        $db->close();
        $lines[] = 'COMMIT;';
        $lines[] = 'PRAGMA foreign_keys=ON;';

        return implode("\n", $lines)."\n";
    }

    protected function quoteSqliteValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'".str_replace("'", "''", (string) $value)."'";
    }

    protected function verifyRestored(): void
    {
        $tables = $this->sqliteTables();
        foreach (self::REQUIRED_TABLES as $required) {
            if (! in_array($required, $tables, true)) {
                throw new RuntimeException('بعد الاستعادة: الجدول المطلوب «'.$required.'» مفقود.');
            }
        }
    }

    /**
     * تقسيم ملف SQL إلى جُمل، مع احترام السلاسل النصية والتعليقات.
     * يرفض أي جملة لا تبدأ ببادئة مسموح بها (حماية من ملفات خبيثة).
     */
    public function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inSingle = false;
        $inDouble = false;
        $inLineComment = false;
        $inBlockComment = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';
            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }
            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }
            if (! $inSingle && ! $inDouble && $ch === '-' && $next === '-') {
                $inLineComment = true;
                $i++;
                continue;
            }
            if (! $inSingle && ! $inDouble && $ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
            if ($ch === "'" && ! $inDouble) {
                if ($inSingle && $next === "'") {
                    $current .= "''";
                    $i++;
                    continue;
                }
                $inSingle = ! $inSingle;
                $current .= $ch;
                continue;
            }
            if ($ch === '"' && ! $inSingle) {
                $inDouble = ! $inDouble;
                $current .= $ch;
                continue;
            }
            if ($ch === ';' && ! $inSingle && ! $inDouble) {
                $statement = trim($current);
                $current = '';
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                continue;
            }
            $current .= $ch;
        }
        $tail = trim($current);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        foreach ($statements as $statement) {
            $upper = strtoupper(ltrim($statement));
            $allowed = false;
            foreach (self::ALLOWED_STATEMENT_PREFIXES as $prefix) {
                if (str_starts_with($upper, $prefix)) {
                    $allowed = true;
                    break;
                }
            }
            if (! $allowed) {
                throw new InvalidArgumentException('ملف SQL غير صالح: جملة غير مسموح بها («'.mb_substr($statement, 0, 40).'…»).');
            }
        }

        return $statements;
    }
}
