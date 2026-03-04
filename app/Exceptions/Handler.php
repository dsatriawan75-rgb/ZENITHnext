<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $dontReport = [];
    protected $dontFlash  = ['current_password', 'password', 'password_confirmation'];

    public function register(): void
    {
        $this->reportable(fn(Throwable $e) => false);
    }

    public function render($request, Throwable $e)
    {
        // Selalu kembalikan JSON untuk route api/*
        if ($request->is('api/*') || $request->expectsJson()) {

            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal',
                    'errors'  => $e->errors(),
                ], 422);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: silakan login terlebih dahulu',
                ], 401);
            }

            $code = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Server error',
            ], $code);
        }

        return parent::render($request, $e);
    }
}
