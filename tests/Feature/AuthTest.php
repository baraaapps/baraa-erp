<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_users_exist_one_per_role(): void
    {
        $this->assertEquals(4, User::count());
        $this->assertEquals(4, Role::count());

        $admin = User::where('email', 'admin@baraaapps.com')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->isAdmin());

        $this->assertTrue(User::where('email', 'accountant@baraaapps.com')->firstOrFail()->hasRole('accountant'));
        $this->assertTrue(User::where('email', 'warehouse@baraaapps.com')->firstOrFail()->hasRole('warehouse'));
        $this->assertTrue(User::where('email', 'sales@baraaapps.com')->firstOrFail()->hasRole('sales'));
    }

    public function test_admin_has_all_permissions(): void
    {
        $admin = User::where('email', 'admin@baraaapps.com')->firstOrFail();
        foreach (['accounting.view', 'inventory.view', 'inventory.manage', 'sales.view', 'sales.manage', 'purchases.view', 'purchases.manage', 'hr.view', 'hr.manage', 'zatca.view', 'audit.view', 'users.manage'] as $permission) {
            $this->assertTrue($admin->hasPermission($permission), "admin should have {$permission}");
        }
    }

    public function test_login_page_renders(): void
    {
        Auth::logout();
        $this->get(route('login'))->assertOk()->assertSee('تسجيل الدخول')->assertSee('admin@baraaapps.com');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        Auth::logout();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('accounting.index'))->assertRedirect(route('login'));
    }

    public function test_login_with_seeded_credentials_works(): void
    {
        Auth::logout();
        $this->post(route('login.attempt'), [
            'email' => 'accountant@baraaapps.com',
            'password' => 'accountant123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs(User::where('email', 'accountant@baraaapps.com')->first());
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_login_with_wrong_password_fails(): void
    {
        Auth::logout();
        $this->post(route('login.attempt'), [
            'email' => 'admin@baraaapps.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_works(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
