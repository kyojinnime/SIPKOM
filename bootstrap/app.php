<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // [BARU] alias 'role' supaya route bisa memakai ->middleware('role:admin')
        $middleware->alias([
            'role' => \App\Http\Middleware\CekRole::class,
        ]);

        // Header keamanan dipasang untuk semua respons (HTML, unduhan, API).
        $middleware->append(\App\Http\Middleware\HeaderKeamanan::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Password dari form halaman tidak boleh ikut ter-flash ke sesi saat validasi gagal.
        $exceptions->dontFlash([
            'password_lama',
            'password_baru',
            'password_baru_confirmation',
        ]);
    })->create();
