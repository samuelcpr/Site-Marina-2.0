<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (!$request->hasSession() || !$request->session()->has('customer_id')) {
                return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
        }

        return $next($request);
    }
}
