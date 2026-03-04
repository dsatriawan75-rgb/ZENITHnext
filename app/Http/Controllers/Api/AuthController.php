<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;

/**
 * AuthController
 * ─────────────────────────────────────────────────────
 * Login via Supabase Auth menggunakan ANON_KEY.
 * Setelah login → dapat JWT token → simpan di session.
 * JWT token ini yang dikirim ke setiap request Supabase
 * sehingga RLS bisa identify user dan apply policy.
 *
 * Routes:
 *   POST /api/auth/login   → login
 *   POST /api/auth/logout  → logout
 *   GET  /api/auth/me      → profil user saat ini
 */
class AuthController extends Controller
{
    protected string $authUrl;
    protected string $anonKey;

    public function __construct()
    {
        $this->authUrl = rtrim(config('supabase.url'), '/') . '/auth/v1';
        $this->anonKey = config('supabase.anon_key');
    }

    // ─── LOGIN ────────────────────────────────────────────────────────────

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        // Hit Supabase Auth endpoint
        $response = Http::withHeaders([
            'apikey'       => $this->anonKey,
            'Content-Type' => 'application/json',
        ])->post($this->authUrl . '/token?grant_type=password', [
            'email'    => $request->email,
            'password' => $request->password,
        ]);

        if (!$response->successful()) {
            $msg = $response->json('error_description')
                ?? $response->json('msg')
                ?? 'Email atau password salah';

            return response()->json([
                'success' => false,
                'message' => $msg,
            ], 401);
        }

        $data = $response->json();

        // Simpan token di session (server-side, aman)
        Session::put('supabase_token',         $data['access_token']);
        Session::put('supabase_refresh_token', $data['refresh_token']);
        Session::put('supabase_user',          $data['user']);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'user'    => [
                'id'    => $data['user']['id'],
                'email' => $data['user']['email'],
            ],
            // Kirim token ke client untuk disimpan di localStorage/cookie
            // agar bisa dipakai di request berikutnya
            'access_token'  => $data['access_token'],
            'refresh_token' => $data['refresh_token'],
            'expires_in'    => $data['expires_in'],
        ]);
    }

    // ─── LOGOUT ───────────────────────────────────────────────────────────

    public function logout(Request $request): JsonResponse
    {
        $token = Session::get('supabase_token')
            ?? $request->bearerToken();

        if ($token) {
            // Revoke token di Supabase
            Http::withHeaders([
                'apikey'        => $this->anonKey,
                'Authorization' => 'Bearer ' . $token,
            ])->post($this->authUrl . '/logout');
        }

        Session::forget(['supabase_token', 'supabase_refresh_token', 'supabase_user']);

        return response()->json(['success' => true, 'message' => 'Logout berhasil']);
    }

    // ─── REFRESH TOKEN ────────────────────────────────────────────────────

    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = Session::get('supabase_refresh_token')
            ?? $request->input('refresh_token');

        if (!$refreshToken) {
            return response()->json(['success' => false, 'message' => 'No refresh token'], 401);
        }

        $response = Http::withHeaders([
            'apikey'       => $this->anonKey,
            'Content-Type' => 'application/json',
        ])->post($this->authUrl . '/token?grant_type=refresh_token', [
            'refresh_token' => $refreshToken,
        ]);

        if (!$response->successful()) {
            Session::forget(['supabase_token', 'supabase_refresh_token', 'supabase_user']);
            return response()->json(['success' => false, 'message' => 'Session expired, silakan login ulang'], 401);
        }

        $data = $response->json();
        Session::put('supabase_token',         $data['access_token']);
        Session::put('supabase_refresh_token', $data['refresh_token']);

        return response()->json([
            'success'       => true,
            'access_token'  => $data['access_token'],
            'expires_in'    => $data['expires_in'],
        ]);
    }

    // ─── ME ───────────────────────────────────────────────────────────────

    public function me(Request $request): JsonResponse
    {
        $token = Session::get('supabase_token')
            ?? $request->bearerToken();

        if (!$token) {
            return response()->json(['success' => false, 'message' => 'Belum login'], 401);
        }

        // Verifikasi token ke Supabase
        $response = Http::withHeaders([
            'apikey'        => $this->anonKey,
            'Authorization' => 'Bearer ' . $token,
        ])->get($this->authUrl . '/user');

        if (!$response->successful()) {
            return response()->json(['success' => false, 'message' => 'Token tidak valid atau expired'], 401);
        }

        $authUser = $response->json();

        return response()->json([
            'success' => true,
            'user'    => [
                'auth_id' => $authUser['id'],
                'email'   => $authUser['email'],
            ],
        ]);
    }
}
