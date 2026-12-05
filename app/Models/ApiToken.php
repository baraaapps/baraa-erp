<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * رمز API شخصي (v1.9).
 *
 * لا حزمة Sanctum في المشروع — نظام بسيط وآمن بكود التطبيق نفسه:
 * رمز عشوائي من 40 حرفًا، يُخزَّن هاش sha256 فقط، ويُمرَّر في الترويسة
 * `Authorization: Bearer <token>`. الرمز الملغى أو المنتهي مرفوض.
 */
class ApiToken extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** هاش الرمز (sha256 سداسي عشري — 64 حرفًا). */
    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * إنشاء رمز جديد لمستخدم.
     *
     * @return array ['token' => ApiToken, 'plain' => string] — النص الكامل
     *         يُعرض مرة واحدة فقط؛ لا يُخزَّن أبدًا في قاعدة البيانات.
     */
    public static function createFor(User $user, string $name, ?Carbon $expiresAt = null): array
    {
        $plain = Str::random(40);

        $token = static::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => static::hash($plain),
            'expires_at' => $expiresAt,
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    /** صالح للاستخدام؟ (غير ملغى وغير منتهٍ). */
    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function revoke(): void
    {
        $this->revoked_at = now();
        $this->save();
    }

    public function touchLastUsed(): void
    {
        $this->last_used_at = now();
        $this->save();
    }
}
