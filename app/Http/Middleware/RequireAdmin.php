<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (!$request->hasSession() || !$request->session()->has('admin_id')) {
                if ($this->shouldReturnJson($request)) {
                    return response()->json(['success' => false, 'message' => 'Nao autorizado.'], 401);
                } else {
                    return redirect('/admin');
                }
            }
        } catch (\Exception $e) {
            if ($this->shouldReturnJson($request)) {
                return response()->json(['success' => false, 'message' => 'Nao autorizado.'], 401);
            } else {
                return redirect('/admin');
            }
        }

        return $next($request);
    }

    private function shouldReturnJson(Request $request): bool
    {
        return $request->expectsJson() || $request->is('api/*');
    }
}
