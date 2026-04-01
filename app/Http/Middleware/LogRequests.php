<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);

        $response = $next($request);

        $duration = round((microtime(true) - $startTime) * 1000, 2);

        Log::info('API Request', [
            'method'     => $request->method(),
            'url'        => $request->fullUrl(),
            'ip'         => $request->ip(),
            'user_agent' => $request->userAgent(),
            'user_id'    => auth()->check() ? auth()->id() : null,
            'status'     => $response->getStatusCode(),
            'duration_ms'=> $duration,
            'input'      => $this->sanitizeInput($request->except(['password', 'password_confirmation', 'current_password', 'token'])),
        ]);

        return $response;
    }

    private function sanitizeInput(array $input): array
    {
        array_walk_recursive($input, function (&$value): void {
            if (is_string($value) && strlen($value) > 500) {
                $value = substr($value, 0, 500).'...[truncated]';
            }
        });

        return $input;
    }
}
