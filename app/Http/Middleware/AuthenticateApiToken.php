<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * مصادقة رموز API (v1.9).
 *
 * يقرأ `Authorization: Bearer <token>`، يطابق هاش sha256 مع جدول
 * `api_tokens`، ويسجّل المستخدم صاحب الرمز في حارس المصادقة حتى تعمل
 * `EnsurePermission` (`permission:...`) على الـ API تمامًا كما على الويب.
 * ثم يفرض حدّ الطلبات: 60 طلبًا في الدقيقة لكل رمز (429 عند التجاوز).
 */
class AuthenticateApiToken
{
    public const RATE_LIMIT_PER_MINUTE = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (! $plain) {
            return $this->unauthenticated('لا يوجد رمز API في ترويسة Authorization.', 'Missing API token.');
        }

        $token = ApiToken::where('token_hash', ApiToken::hash($plain))->first();

        if (! $token || ! $token->isValid()) {
            return $this->unauthenticated('رمز API غير صالح أو ملغى أو منتهٍ.', 'Invalid, revoked or expired API token.');
        }

        $key = 'api-token:'.$token->id;

        if (RateLimiter::tooManyAttempts($key, self::RATE_LIMIT_PER_MINUTE)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'rate_limited',
                    'message' => 'تجاوزت حد الطلبات المسموح (60 طلبًا في الدقيقة) — أعد المحاولة بعد قليل.',
                    'message_en' => 'Rate limit exceeded (60 requests per minute).',
                    'retry_after_seconds' => RateLimiter::availableIn($key),
                ],
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($key))
                ->header('X-RateLimit-Limit', (string) self::RATE_LIMIT_PER_MINUTE)
                ->header('X-RateLimit-Remaining', '0');
        }

        RateLimiter::hit($key, self::RATE_LIMIT_PER_MINUTE);
        $token->touchLastUsed();

        Auth::setUser($token->user);
        $request->attributes->set('api_token', $token);

        $response = $next($request);

        $response->headers->set('X-RateLimit-Limit', (string) self::RATE_LIMIT_PER_MINUTE);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($key, self::RATE_LIMIT_PER_MINUTE));

        return $response;
    }

    protected function unauthenticated(string $message, string $messageEn): Response
    {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'unauthenticated',
                'message' => $message,
                'message_en' => $messageEn,
            ],
        ], 401);
    }
}
