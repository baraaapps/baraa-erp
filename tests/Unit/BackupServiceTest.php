<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class BackupServiceTest extends TestCase
{
    use RefreshDatabase;

    protected BackupService $service;

    /** ملفات نسخ أُنشئت قبل الاختبار (لا تُمسح في tearDown). */
    protected array $preExisting = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(BackupService::class);
        $this->preExisting = array_map('basename', glob($this->service->directory().'/*.sql') ?: []);
    }

    protected function tearDown(): void
    {
        // حذف ملفات النسخ التي أنشأها هذا الاختبار فقط.
        foreach (glob($this->service->directory().'/*.sql') ?: [] as $path) {
            if (! in_array(basename($path), $this->preExisting, true)) {
                @unlink($path);
                @unlink($path.'.meta.json');
            }
        }
        foreach (glob($this->service->tmpDirectory().'/*') ?: [] as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function test_dump_contains_schema_and_data(): void
    {
        Product::create([
            'sku' => 'BK-TEST-1', 'name' => 'منتج اختبار النسخة',
            'cost_price' => 100, 'sale_price' => 150,
        ]);

        $dump = $this->service->generateSqlDump();

        $this->assertStringContainsString('CREATE TABLE "products"', $dump);
        $this->assertStringContainsString('CREATE TABLE "users"', $dump);
        $this->assertStringContainsString('منتج اختبار النسخة', $dump);
        $this->assertStringContainsString("INSERT INTO \"products\"", $dump);
    }

    public function test_create_backup_writes_file_and_sidecar(): void
    {
        $admin = User::where('email', 'admin@baraaapps.com')->firstOrFail();
        $path = $this->service->createBackup($admin, 'manual');

        $this->assertFileExists($path);
        $this->assertGreaterThan(0, filesize($path));
        $this->assertMatchesRegularExpression('/baraa-erp-backup-\d{4}-\d{2}-\d{2}-\d{6}\.sql$/', basename($path));
        $this->assertFileExists($path.'.meta.json');
        $meta = json_decode((string) file_get_contents($path.'.meta.json'), true);
        $this->assertSame('مدير براعة', $meta['created_by_name']);
        $this->assertSame('manual', $meta['type']);

        $list = $this->service->listBackups();
        $this->assertNotEmpty($list);
        $this->assertSame(basename($path), $list[0]['filename']);
        $this->assertSame('مدير براعة', $list[0]['created_by_name']);
    }

    public function test_validate_accepts_own_dump(): void
    {
        $path = $this->service->createBackup(null, 'manual');
        $check = $this->service->validateSqlDump($path);

        $this->assertTrue($check['ok']);
        $this->assertNull($check['error']);
        $this->assertContains('users', $check['tables']);
        $this->assertGreaterThan(0, $check['inserts']);
    }

    public function test_validate_rejects_empty_and_text_files(): void
    {
        $dir = $this->service->directory();
        $empty = $dir.'/test-empty.sql';
        file_put_contents($empty, '');
        $this->assertFalse($this->service->validateSqlDump($empty)['ok']);
        $this->assertStringContainsString('فارغ', $this->service->validateSqlDump($empty)['error']);
        @unlink($empty);

        $text = $dir.'/test-text.sql';
        file_put_contents($text, "hello world\nthis is not a backup\n");
        $check = $this->service->validateSqlDump($text);
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('users', $check['error']);
        @unlink($text);
    }

    public function test_validate_rejects_dump_missing_required_table(): void
    {
        $dir = $this->service->directory();
        $path = $dir.'/test-partial.sql';
        file_put_contents($path, "CREATE TABLE \"products\" (id INTEGER PRIMARY KEY);\nINSERT INTO \"products\" (id) VALUES (1);\n");
        $check = $this->service->validateSqlDump($path);
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('users', $check['error']);
        @unlink($path);
    }

    public function test_split_rejects_dangerous_statements(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/غير مسموح/');
        $this->service->splitSqlStatements("CREATE TABLE \"users\" (id INTEGER);\nDROP TABLE \"users\";\n");
    }

    public function test_restore_brings_back_deleted_data_and_creates_safety_backup(): void
    {
        $product = Product::create([
            'sku' => 'BK-TEST-2', 'name' => 'منتج سيُحذف ثم يعود',
            'cost_price' => 50, 'sale_price' => 80,
        ]);
        $backupPath = $this->service->createBackup(null, 'manual');

        $product->delete();
        $this->assertNull(Product::where('sku', 'BK-TEST-2')->first());

        $safety = $this->service->restore($backupPath, 'sql');

        $this->assertNotNull(Product::where('sku', 'BK-TEST-2')->first());
        $this->assertSame('منتج سيُحذف ثم يعود', Product::where('sku', 'BK-TEST-2')->first()->name);
        $this->assertStringContainsString('safety', $safety);
        $this->assertFileExists($this->service->directory().DIRECTORY_SEPARATOR.$safety);
        $list = $this->service->listBackups();
        $this->assertContains($safety, array_column($list, 'filename'));
    }

    public function test_restore_rejects_invalid_sql_file(): void
    {
        $dir = $this->service->directory();
        $path = $dir.'/test-bad.sql';
        file_put_contents($path, "SELECT 1;\n");
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service->restoreSql($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_validate_sqlite_file_and_restore_from_it(): void
    {
        // بناء ملف SQLite صغير مباشرةً (VACUUM INTO لا يعمل داخل معاملة
        // الاختبار المفتوحة) يحمل الجداول المطلوبة وصف مستخدم واحد.
        $tmp = $this->service->directory().'/test-raw.sqlite';
        @unlink($tmp);
        $db = new \SQLite3($tmp);
        foreach (BackupService::REQUIRED_TABLES as $table) {
            $db->exec('CREATE TABLE "'.$table.'" (id INTEGER PRIMARY KEY, name TEXT)');
        }
        $db->exec("INSERT INTO \"users\" (id, name) VALUES (1, 'مستخدم النسخة')");
        $db->close();

        $check = $this->service->validateSqliteFile($tmp);
        $this->assertTrue($check['ok'], $check['error'] ?? '');
        $this->assertContains('users', $check['tables']);
        $this->assertSame(1, $check['inserts']);

        $this->service->restoreSqlite($tmp);
        $this->assertSame('مستخدم النسخة', DB::table('users')->where('id', 1)->value('name'));
        @unlink($tmp);

        $bad = $this->service->directory().'/test-bad.sqlite';
        file_put_contents($bad, 'not a sqlite file at all........');
        $this->assertFalse($this->service->validateSqliteFile($bad)['ok']);
        @unlink($bad);
    }
}
