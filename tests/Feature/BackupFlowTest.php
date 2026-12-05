<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BackupFlowTest extends TestCase
{
    use RefreshDatabase;

    protected array $preExisting = [];

    protected function setUp(): void
    {
        parent::setUp();
        $service = app(BackupService::class);
        $this->preExisting = array_map('basename', glob($service->directory().'/*.sql') ?: []);
    }

    protected function tearDown(): void
    {
        $service = app(BackupService::class);
        foreach (glob($service->directory().'/*.sql') ?: [] as $path) {
            if (! in_array(basename($path), $this->preExisting, true)) {
                @unlink($path);
                @unlink($path.'.meta.json');
            }
        }
        foreach (glob($service->tmpDirectory().'/*') ?: [] as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    protected function backupFile(): UploadedFile
    {
        $service = app(BackupService::class);
        $path = $service->createBackup($this->user('admin@baraaapps.com'), 'manual');
        // نسخة في مجلد النسخ المؤقت (على القرص الرئيسي لا /tmp الممتلئ
        // أحيانًا): عميل الاختبار ينقل الملف المرفوع أثناء بناء الطلب،
        // فلا يجوز أن يكون المصدر هو ملف النسخة نفسه.
        $copy = $service->tmpDirectory().DIRECTORY_SEPARATOR.'upload-'.bin2hex(random_bytes(8)).'.sql';
        copy($path, $copy);

        return new UploadedFile($copy, 'baraa-erp-backup-test.sql', 'application/sql', null, true);
    }

    public function test_backups_page_loads_for_admin(): void
    {
        $this->get(route('backups.index'))
            ->assertOk()
            ->assertSee('النسخ الاحتياطي والاستعادة')
            ->assertSee('تنزيل نسخة احتياطية الآن')
            ->assertSee('سجل النسخ الاحتياطية');
    }

    public function test_download_returns_valid_sql_file(): void
    {
        Product::create(['sku' => 'BK-F1', 'name' => 'منتج التنزيل', 'cost_price' => 10, 'sale_price' => 20]);

        $response = $this->post(route('backups.download'));

        $response->assertOk();
        $response->assertDownload();
        // BinaryFileResponse يُبثّ محتواه: يُقرأ من الملف نفسه لا من getContent().
        $content = file_get_contents($response->getFile()->getPathname());
        $this->assertNotEmpty($content);
        $this->assertStringContainsString('CREATE TABLE "products"', $content);
        $this->assertStringContainsString('منتج التنزيل', $content);
    }

    public function test_full_backup_modify_restore_cycle_via_http(): void
    {
        $product = Product::create(['sku' => 'BK-F2', 'name' => 'منتج الدورة الكاملة', 'cost_price' => 30, 'sale_price' => 60]);
        $upload = $this->backupFile();

        // تعديل البيانات بعد النسخة: حذف المنتج + إضافة منتج لم يكن في النسخة.
        $product->delete();
        Product::create(['sku' => 'BK-F2-NEW', 'name' => 'منتج جديد بعد النسخة', 'cost_price' => 1, 'sale_price' => 2]);
        $this->assertNull(Product::where('sku', 'BK-F2')->first());

        // الخطوة 1: رفع الملف → شاشة التأكيد.
        $this->post(route('backups.restore.upload'), ['backup_file' => $upload])
            ->assertOk()
            ->assertSee('تأكيد الاستعادة')
            ->assertSee('اكتب كلمة')
            ->assertSee('تنزيل نسخة من البيانات الحالية أولًا');

        // استخراج رمز الملف المؤقت من شاشة التأكيد.
        $service = app(BackupService::class);
        $tmpFiles = glob($service->tmpDirectory().'/*.sql') ?: [];
        $this->assertCount(1, $tmpFiles);
        $token = basename($tmpFiles[0]);

        // الخطوة 2: تأكيد الاستعادة بكتابة الكلمة.
        $this->post(route('backups.restore.confirm'), [
            'token' => $token,
            'confirmation' => 'استعادة',
        ])->assertRedirect(route('dashboard'));

        // البيانات عادت كما في النسخة، والمنتج الجديد اختفى.
        $this->assertNotNull(Product::where('sku', 'BK-F2')->first());
        $this->assertSame('منتج الدورة الكاملة', Product::where('sku', 'BK-F2')->first()->name);
        $this->assertNull(Product::where('sku', 'BK-F2-NEW')->first());

        // نسخة الأمان أُنشئت قبل الاستعادة وتظهر في السجل.
        $list = $service->listBackups();
        $this->assertNotEmpty(array_filter($list, fn ($b) => $b['type'] === 'safety'));
    }

    public function test_wrong_confirmation_word_is_rejected_and_data_unchanged(): void
    {
        $product = Product::create(['sku' => 'BK-F3', 'name' => 'منتج كلمة التأكيد', 'cost_price' => 5, 'sale_price' => 9]);
        $upload = $this->backupFile();
        $product->delete();

        $this->post(route('backups.restore.upload'), ['backup_file' => $upload])->assertOk();
        $service = app(BackupService::class);
        $token = basename((glob($service->tmpDirectory().'/*.sql') ?: [''])[0]);

        $this->post(route('backups.restore.confirm'), [
            'token' => $token,
            'confirmation' => 'موافق',
        ])->assertSessionHasErrors('confirmation');

        $this->assertNull(Product::where('sku', 'BK-F3')->first());
    }

    public function test_invalid_file_upload_is_rejected(): void
    {
        $bad = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $this->post(route('backups.restore.upload'), ['backup_file' => $bad])
            ->assertSessionHasErrors('backup_file');

        $this->assertSame([], glob(app(BackupService::class)->tmpDirectory().'/*') ?: []);
    }

    public function test_corrupted_sql_upload_is_rejected(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bad-backup').'.sql';
        file_put_contents($tmp, "CREATE TABLE \"products\" (id INTEGER PRIMARY KEY);\n");
        $bad = new UploadedFile($tmp, 'bad.sql', 'application/sql', null, true);

        $this->post(route('backups.restore.upload'), ['backup_file' => $bad])
            ->assertSessionHasErrors('backup_file');
        @unlink($tmp);
    }

    public function test_stored_backup_can_be_downloaded_from_history(): void
    {
        $this->post(route('backups.download'))->assertOk();
        $service = app(BackupService::class);
        $list = $service->listBackups();
        $this->assertNotEmpty($list);

        $this->get(route('backups.download-stored', $list[0]['filename']))
            ->assertOk()
            ->assertHeader('Content-Disposition');
    }

    public function test_non_admin_gets_403_on_backup_routes(): void
    {
        $this->actingAs($this->user('warehouse@baraaapps.com'));

        $this->get(route('backups.index'))->assertForbidden();
        $this->post(route('backups.download'))->assertForbidden();
        $this->get(route('backups.restore'))->assertForbidden();
        $this->post(route('backups.restore.upload'), [
            'backup_file' => $this->backupFile(),
        ])->assertForbidden();
        $this->post(route('backups.restore.confirm'), [
            'token' => 'x.sql', 'confirmation' => 'استعادة',
        ])->assertForbidden();
    }

    public function test_accountant_gets_403_on_backup_routes(): void
    {
        $this->actingAs($this->user('accountant@baraaapps.com'));
        $this->get(route('backups.index'))->assertForbidden();
    }
}
