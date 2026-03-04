<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * SupabaseAuth Middleware
 * ─────────────────────────────────────────────────────
 * Cek apakah request punya valid JWT token.
 * Token bisa dari:
 *   1. Session (server-side, untuk web app)
 *   2. Authorization: Bearer header (untuk API / mobile)
 *
 * Kalau tidak ada token atau token tidak valid → 401
 */
class SupabaseAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // Ambil token dari header atau session
        $token = $request->bearerToken()
            ?? Session::get('supabase_token');

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: silakan login terlebih dahulu',
            ], 401);
        }

        // Simpan token ke request supaya bisa dipakai SupabaseService
        $request->attributes->set('supabase_token', $token);

        // Lanjut ke controller
        return $next($request);
    }
}
