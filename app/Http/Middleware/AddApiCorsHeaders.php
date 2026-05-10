<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AddApiCorsHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            $response = response()->noContent();
        } else {
            try {
                $response = $next($request);
            } catch (Throwable $exception) {
                $status = $exception instanceof HttpExceptionInterface
                    ? $exception->getStatusCode()
                    : 500;

                $response = response()->json([
                    'success' => false,
                    'message' => $exception->getMessage() ?: 'Erro interno da API.',
                ], $status);
            }
        }

        $origin = $request->headers->get('Origin');

        if ($this->isAllowedOrigin($origin)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Vary', 'Origin');
        }

        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', $request->headers->get('Access-Control-Request-Headers', '*'));
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }

    private function isAllowedOrigin(?string $origin): bool
    {
        if (! $origin) {
            return false;
        }

        return (bool) preg_match('/^http:\/\/(localhost|127\.0\.0\.1):\d+$/', $origin);
    }
}
