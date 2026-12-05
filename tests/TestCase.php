<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // اختبارات Feature تستخدم RefreshDatabase: جهّز الأدوار والصلاحيات
        // وسجّل الدخول كمدير نظام افتراضيًا، حتى تبقى اختبارات الوحدات
        // السابقة (التي تستدعي المسارات دون مصادقة) خضراء.
        // اختبارات الصلاحيات نفسها تسجّل الخروج / تتبدّل المستخدمين صراحةً.
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class))) {
            $this->seed(\Database\Seeders\RolesPermissionsSeeder::class);
            $admin = \App\Models\User::where('email', 'admin@baraaapps.com')->first();
            if ($admin) {
                $this->actingAs($admin);
            }
        }
    }
}
