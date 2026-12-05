<?php

namespace Database\Seeders;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * رمز API تجريبي (v1.9) لحساب المدير — قيمته موثقة في README وdocs/api.md
 * ليتعلم عليها المطوّرون فورًا. رمز تجريبي فقط: ألغِه وأنشئ رمزًا جديدًا
 * من صفحة «رموز API» قبل أي استخدام حقيقي.
 */
class ApiTokenSeeder extends Seeder
{
    public const DEMO_TOKEN = 'baraa-demo-token-20261205-00000000000001';

    public function run(): void
    {
        $admin = User::where('email', 'admin@baraaapps.com')->first();

        if (! $admin) {
            return;
        }

        if (ApiToken::where('token_hash', ApiToken::hash(self::DEMO_TOKEN))->exists()) {
            return;
        }

        ApiToken::create([
            'user_id' => $admin->id,
            'name' => 'رمز تجريبي (موثق في README)',
            'token_hash' => ApiToken::hash(self::DEMO_TOKEN),
        ]);
    }
}
