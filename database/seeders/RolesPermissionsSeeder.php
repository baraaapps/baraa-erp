<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * الأدوار والصلاحيات والمستخدمون التجريبيون (v1.1).
 * كلمات المرور تجريبية ويجب تغييرها في الإنتاج — انظر README.
 */
class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // name => [label, module]
            'accounting.view' => ['عرض المحاسبة', 'accounting'],
            'accounting.manage' => ['إدارة المحاسبة (أصول ثابتة وإهلاك)', 'accounting'],
            'inventory.view' => ['عرض المخزون', 'inventory'],
            'inventory.manage' => ['إدارة المخزون (إضافة/تعديل)', 'inventory'],
            'sales.view' => ['عرض المبيعات', 'sales'],
            'sales.manage' => ['إدارة المبيعات (إنشاء فواتير وعروض)', 'sales'],
            'purchases.view' => ['عرض المشتريات', 'purchases'],
            'purchases.manage' => ['إدارة المشتريات', 'purchases'],
            'hr.view' => ['عرض الموارد البشرية', 'hr'],
            'hr.manage' => ['إدارة الموارد البشرية', 'hr'],
            'zatca.view' => ['عرض الفوترة الإلكترونية', 'zatca'],
            'audit.view' => ['عرض سجل التدقيق', 'audit'],
            'users.manage' => ['إدارة المستخدمين والأدوار', 'users'],
            'backups.manage' => ['إدارة النسخ الاحتياطي والاستعادة', 'admin'],
        ];

        foreach ($permissions as $name => [$label, $module]) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label, 'module' => $module]);
        }

        // مصفوفة الأدوار: كل دور وصلاحياته.
        $roles = [
            'admin' => [
                'label' => 'مدير النظام',
                'permissions' => array_keys($permissions), // كل الصلاحيات
            ],
            'accountant' => [
                'label' => 'محاسب',
                'permissions' => [
                    'accounting.view', 'accounting.manage', 'sales.view', 'purchases.view',
                    'hr.view', 'zatca.view', 'audit.view',
                ],
            ],
            'warehouse' => [
                'label' => 'أمين مستودع',
                'permissions' => ['inventory.view', 'inventory.manage'],
            ],
            'sales' => [
                'label' => 'مندوب مبيعات',
                'permissions' => ['sales.view', 'sales.manage', 'inventory.view', 'zatca.view'],
            ],
        ];

        $roleModels = [];
        foreach ($roles as $name => $data) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $data['label']]);
            $role->permissions()->sync(
                Permission::whereIn('name', $data['permissions'])->pluck('id')
            );
            $roleModels[$name] = $role;
        }

        $users = [
            [
                'name' => 'مدير براعة', 'email' => 'admin@baraaapps.com',
                'password' => 'admin123', 'role' => 'admin',
            ],
            [
                'name' => 'سارة المحاسبة', 'email' => 'accountant@baraaapps.com',
                'password' => 'accountant123', 'role' => 'accountant',
            ],
            [
                'name' => 'محمد أمين المستودع', 'email' => 'warehouse@baraaapps.com',
                'password' => 'warehouse123', 'role' => 'warehouse',
            ],
            [
                'name' => 'خالد مندوب المبيعات', 'email' => 'sales@baraaapps.com',
                'password' => 'sales123', 'role' => 'sales',
            ],
        ];

        foreach ($users as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                ['name' => $data['name'], 'password' => Hash::make($data['password'])]
            );
            $user->roles()->sync([$roleModels[$data['role']]->id]);
        }
    }
}
