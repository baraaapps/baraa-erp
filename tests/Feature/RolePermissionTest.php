<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * مصفوفة الصلاحيات: كل دور يصل إلى مساراته فقط، وغير المصرّح يرى 403 عربية.
 */
class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // TestCase يسجّل دخول المدير افتراضيًا؛ هنا نبدأ كضيف ونتبدّل صراحةً.
        Auth::logout();
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** [مسار، الدور المسموح، الدور الممنوع] — الدور الممنوع يجب أن يرى 403. */
    public static function matrixProvider(): array
    {
        return [
            'accounting' => ['accounting.index', 'accountant@baraaapps.com', 'warehouse@baraaapps.com'],
            'inventory view' => ['inventory.products', 'warehouse@baraaapps.com', 'accountant@baraaapps.com'],
            'inventory create' => ['inventory.products.create', 'warehouse@baraaapps.com', 'sales@baraaapps.com'],
            'sales view' => ['sales.customers', 'sales@baraaapps.com', 'warehouse@baraaapps.com'],
            'sales create' => ['sales.customers.create', 'sales@baraaapps.com', 'accountant@baraaapps.com'],
            'purchases view' => ['purchases.suppliers', 'accountant@baraaapps.com', 'warehouse@baraaapps.com'],
            'purchases create' => ['purchases.suppliers.create', 'admin@baraaapps.com', 'accountant@baraaapps.com'],
            'hr view' => ['hr.employees', 'accountant@baraaapps.com', 'sales@baraaapps.com'],
            'hr create' => ['hr.employees.create', 'admin@baraaapps.com', 'accountant@baraaapps.com'],
            'zatca' => ['zatca.example', 'sales@baraaapps.com', 'warehouse@baraaapps.com'],
            'audit log' => ['audit.index', 'accountant@baraaapps.com', 'warehouse@baraaapps.com'],
        ];
    }

    #[DataProvider('matrixProvider')]
    public function test_role_matrix(string $route, string $allowedEmail, string $deniedEmail): void
    {
        $this->actingAs($this->user($allowedEmail))
            ->get(route($route))
            ->assertOk();

        $this->actingAs($this->user($deniedEmail))
            ->get(route($route))
            ->assertForbidden();
    }

    public function test_admin_can_access_everything(): void
    {
        $admin = $this->user('admin@baraaapps.com');
        foreach (['dashboard', 'accounting.index', 'inventory.products', 'inventory.products.create', 'sales.customers', 'sales.customers.create', 'purchases.suppliers', 'hr.employees', 'zatca.example', 'audit.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk("admin should access {$route}");
        }
    }

    public function test_sales_role_cannot_access_accounting_or_hr(): void
    {
        $sales = $this->user('sales@baraaapps.com');
        $this->actingAs($sales)->get(route('accounting.index'))->assertForbidden();
        $this->actingAs($sales)->get(route('hr.employees'))->assertForbidden();
        $this->actingAs($sales)->get(route('audit.index'))->assertForbidden();
        // لكن يصل للوحة التحكم والمبيعات والمخزون (عرضًا)
        $this->actingAs($sales)->get(route('dashboard'))->assertOk();
        $this->actingAs($sales)->get(route('sales.invoices'))->assertOk();
        $this->actingAs($sales)->get(route('inventory.products'))->assertOk();
    }

    public function test_warehouse_role_cannot_write_sales(): void
    {
        $warehouse = $this->user('warehouse@baraaapps.com');
        $this->actingAs($warehouse)
            ->post(route('sales.customers.store'), ['name' => 'عميل ممنوع'])
            ->assertForbidden();
        $this->assertDatabaseMissing('customers', ['name' => 'عميل ممنوع']);
    }

    public function test_forbidden_page_is_arabic(): void
    {
        $this->actingAs($this->user('warehouse@baraaapps.com'))
            ->get(route('accounting.index'))
            ->assertForbidden()
            ->assertSee('غير مصرّح بالوصول');
    }
}
