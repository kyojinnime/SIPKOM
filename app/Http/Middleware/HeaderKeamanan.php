<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons HTML.
 * CSP dibuat ketat tetapi tetap mengizinkan Google Fonts yang dipakai layout,
 * pratinjau PDF same-origin, gambar data/blob, dan gaya inline yang sudah ada.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Cegah browser menebak tipe berkas dan membingkai halaman di situs lain.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            "frame-src 'self' blob:",
            "media-src 'self'",
            "manifest-src 'self'",
        ]));

        // Jangan bocorkan versi PHP; server bisa menambahkannya di luar Laravel.
        $response->headers->remove('X-Powered-By');
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }

        // Halaman autentikasi tidak boleh disimpan di cache browser/proxy.
        if ($request->routeIs('login', 'login.proses', 'password.*')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        }

        // Data mahasiswa bersifat pribadi: jangan biarkan halaman yang sudah login
        // tampil lagi dari cache browser setelah pengguna keluar di perangkat bersama.
        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        // HSTS hanya masuk akal (dan hanya dikirim) lewat HTTPS.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
