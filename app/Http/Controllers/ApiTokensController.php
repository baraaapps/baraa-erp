<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Database\Seeders\ApiTokenSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * إدارة رموز API الشخصية من واجهة الويب (v1.9) + صفحة التوثيق.
 * كل مستخدم يدير رموزه الخاصة فقط؛ النص الكامل يُعرض مرة واحدة
 * عند الإنشاء (في الجلسة) ثم لا يمكن استرجاعه أبدًا.
 */
class ApiTokensController extends Controller
{
    public function index(Request $request): View
    {
        $tokens = ApiToken::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->get();

        $plainToken = $request->session()->get('plain_api_token');

        return view('api.tokens', compact('tokens', 'plainToken'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'expires_at' => 'nullable|date|after:today',
        ]);

        $created = ApiToken::createFor($request->user(), $data['name'], isset($data['expires_at']) ? \Carbon\Carbon::parse($data['expires_at']) : null);

        return redirect()->route('api.tokens')
            ->with('plain_api_token', $created['plain'])
            ->with('success', 'تم إنشاء الرمز «'.$data['name'].'» — انسخه الآن، فلن يظهر مرة أخرى.');
    }

    public function revoke(Request $request, ApiToken $token): RedirectResponse
    {
        if ($token->user_id !== $request->user()->id) {
            abort(403);
        }

        $token->revoke();

        return redirect()->route('api.tokens')->with('success', 'تم إلغاء الرمز «'.$token->name.'».');
    }

    /** صفحة توثيق الـ API بأمثلة حقيقية من البيانات المزروعة. */
    public function docs(): View
    {
        $demoToken = ApiTokenSeeder::DEMO_TOKEN;
        $customer = \App\Models\Customer::orderBy('id')->first();
        $product = \App\Models\Product::orderBy('id')->first();
        $invoice = \App\Models\Invoice::where('status', 'issued')->orderByDesc('id')->first()
            ?? \App\Models\Invoice::orderByDesc('id')->first();
        $baseUrl = rtrim((string) config('app.url'), '/');

        return view('api.docs', compact('demoToken', 'customer', 'product', 'invoice', 'baseUrl'));
    }
}
