<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يتحقق أن المستخدم المسجّل يملك الصلاحية المطلوبة.
 * الاستخدام في المسارات: ->middleware('permission:accounting.view')
 * غير المسجّل يُحوَّل لصفحة الدخول، ومن لا يملك الصلاحية يرى صفحة 403 عربية.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->hasPermission($permission)) {
            abort(403);
        }

        return $next($request);
    }
}
