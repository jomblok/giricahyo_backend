<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengembalikan alamat IP pengguna yang sebenarnya di balik proxy Railway.
 *
 * Di Railway setiap permintaan datang dari proxy internalnya (100.64.x.x).
 * Tanpa ini Jejak Audit mencatat IP proxy, dan batas percobaan login dihitung
 * bersama untuk semua pengguna yang kebetulan lewat proxy yang sama.
 *
 * Yang dibaca X-Real-IP, header yang didokumentasikan Railway untuk IP klien,
 * bukan X-Forwarded-For. Header itu hanya dipercaya kalau pengirimnya memang
 * jaringan proxy; permintaan langsung tidak bisa mengaku-aku IP lain.
 */
class IpAsliPengguna
{
    private const JARINGAN_PROXY = '100.64.0.0/10';

    public function handle(Request $request, Closure $next): Response
    {
        $pengirim = (string) $request->server('REMOTE_ADDR');
        $asli     = $request->header('X-Real-IP');

        if (filter_var($asli, FILTER_VALIDATE_IP) && IpUtils::checkIp($pengirim, self::JARINGAN_PROXY)) {
            $request->server->set('REMOTE_ADDR', $asli);
        }

        return $next($request);
    }
}
