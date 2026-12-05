<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * قاعدة متحكمات API (v1.9): الغلاف الموحد للاستجابات.
 *
 * نجاح:   {"success": true, "data": ..., "meta": {...}}
 * خطأ:    {"success": false, "error": {"code", "message" (عربي), "message_en", "errors?", "errors_en?"}}
 */
abstract class ApiController extends Controller
{
    protected function ok(mixed $data, int $status = 200, ?array $meta = null): JsonResponse
    {
        $payload = ['success' => true, 'data' => $data];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    protected function error(
        string $code,
        string $message,
        string $messageEn,
        int $status,
        ?array $errors = null,
        ?array $errorsEn = null,
    ): JsonResponse {
        $error = [
            'code' => $code,
            'message' => $message,
            'message_en' => $messageEn,
        ];

        if ($errors !== null) {
            $error['errors'] = $errors;
        }

        if ($errorsEn !== null) {
            $error['errors_en'] = $errorsEn;
        }

        return response()->json(['success' => false, 'error' => $error], $status);
    }

    /** عدد العناصر في الصفحة: `per_page` من 1 إلى 100، الافتراضي 15. */
    protected function perPage(Request $request): int
    {
        return max(1, min(100, (int) $request->query('per_page', 15)));
    }

    /** ترقيم صفحات موحد مع `meta` (current_page / per_page / total / last_page). */
    protected function paginated(LengthAwarePaginator $paginator, callable $transform): JsonResponse
    {
        return $this->ok(
            $paginator->getCollection()->map($transform)->values()->all(),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }
}
