<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $email = trim((string)$request->input('email', ''));
        $password = (string)$request->input('password', '');

        if ($email === '' || $password === '') {
            return response()->json(['success' => false, 'message' => 'Credenciais invalidas.'], 400);
        }

        $user = DB::table('admins')->where('email', $email)->first();
        if (!$user || !(bool)$user->active || !password_verify($password, (string)$user->password_hash)) {
            return response()->json(['success' => false, 'message' => 'Credenciais invalidas.'], 401);
        }

        try {
            if ($request->hasSession()) {
                $request->session()->put('admin_id', (int)$user->id);
            }
        } catch (\Exception $e) {
            // Ignore session errors during login
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => (int)$user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        try {
            if ($request->hasSession()) {
                $request->session()->forget('admin_id');
            }
        } catch (\Exception $e) {
            // Ignore session errors
        }

        return response()->json(['success' => true]);
    }

    public function me(Request $request)
    {
        try {
            if (!$request->hasSession() || !$request->session()->has('admin_id')) {
                return response()->json(['authenticated' => false]);
            }
        } catch (\Exception $e) {
            return response()->json(['authenticated' => false]);
        }

        try {
            $adminId = $request->hasSession() ? (int)$request->session()->get('admin_id') : 0;
            if (!$adminId) {
                return response()->json(['authenticated' => false]);
            }
        } catch (\Exception $e) {
            return response()->json(['authenticated' => false]);
        }

        $user = DB::table('admins')->select('id', 'name', 'email')
            ->where('id', $adminId)
            ->first();

        return response()->json(['authenticated' => true, 'user' => $user]);
    }
}
