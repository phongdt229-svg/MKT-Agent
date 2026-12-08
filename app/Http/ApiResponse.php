<?php

namespace App\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/** Định dạng response thống nhất (API_SPECIFICATION §2-3). */
class ApiResponse
{
    public static function ok(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        if ($data instanceof LengthAwarePaginator) {
            $meta['pagination'] = [
                'page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
            ];
            $data = $data->items();
        }

        return response()->json([
            'data' => $data,
            'meta' => array_merge(['request_id' => request()->attributes->get('request_id')], $meta),
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }

    public static function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details) {
            $error['details'] = $details;
        }

        return response()->json([
            'error' => $error,
            'meta' => ['request_id' => request()->attributes->get('request_id')],
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }
}
