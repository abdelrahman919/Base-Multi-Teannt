<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Unified API response envelope for the entire application.
 *
 * Every API response — success or error — must go through this class.
 * Never use response()->json() directly in controllers or middleware.
 *
 * Success envelope:
 *   { "success": true,  "message": "...", "data": {...|[...]|null} }
 *
 * Error envelope:
 *   { "success": false, "message": "...", "errors": {...} }
 */
class ApiResponse
{
    /**
     * Return a successful JSON response.
     *
     * @param  JsonResource|ResourceCollection|array<mixed>|null  $data
     */
    public static function success(
        JsonResource|ResourceCollection|array|null $data,
        string $message,
        int $status = 200,
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data'    => null,
        ];

        if ($data instanceof JsonResource || $data instanceof ResourceCollection) {
            // Resolve the resource to its array representation without the
            // default JsonResource wrapper (we provide our own envelope).
            $payload['data'] = $data->resolve();
        } else {
            $payload['data'] = $data;
        }

        return response()->json($payload, $status);
    }

    /**
     * Return an error JSON response.
     *
     * @param  array<string, mixed>  $errors
     */
    public static function error(
        string $message,
        int $status,
        array $errors = [],
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }
}
