<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Paling depan: pembatas laju dan Jejak Audit membaca IP pengguna.
        $middleware->prepend(\App\Http\Middleware\IpAsliPengguna::class);

        // CORS — izinkan request dari frontend React
        $middleware->api(prepend: [
            \Illuminate\Http\Middleware\HandleCors::class,
            // Di depan middleware lain (hanya setelah CORS) supaya angka
            // "total"-nya mencakup pembatas laju yang membaca cache.
            \App\Http\Middleware\ServerTiming::class,
        ]);

        // Header keamanan pada SEMUA respons /api. Sebelumnya tidak ada satu
        // pun — lihat alasan tiap header di App\Http\Middleware\SecurityHeaders.
        $middleware->api(append: [
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        // Batas laju untuk semua route /api (limiter 'api' didefinisikan di
        // AppServiceProvider). Laravel 11 tidak memasang ini sendiri.
        $middleware->throttleApi();

        // Alias middleware untuk JWT
        $middleware->alias([
            'jwt' => \App\Http\Middleware\JwtMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Return JSON untuk semua error di API
        $exceptions->render(function (\Throwable $e, $request) {
            if ($request->is('api/*')) {
                if ($e instanceof \Illuminate\Validation\ValidationException) {
                    return response()->json([
                        'message' => 'Isian belum benar. Periksa lagi lalu coba kirim.',
                        'errors'  => $e->errors(),
                    ], 422);
                }
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                    // ModelNotFoundException DIPERIKSA LEWAT getPrevious(), bukan
                    // langsung. Laravel sudah mengubahnya menjadi
                    // NotFoundHttpException (prepareException) SEBELUM callback
                    // ini dipanggil, jadi `$e instanceof ModelNotFoundException`
                    // tidak pernah benar. Cabang seperti itu dulu ada di sini dan
                    // tidak pernah jalan: 404 jatuh ke baris di bawah dan
                    // membalas "No query results for model [App\Models\Tree] X"
                    // — nama kelas internal, ke siapa pun, termasuk lewat
                    // endpoint publik pohon yang dibuka tanpa login. Itu terjadi
                    // juga saat APP_DEBUG=false, karena pesan HttpException
                    // dianggap aman untuk diteruskan.
                    if ($e->getPrevious() instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                        return response()->json(['message' => 'Data tidak ditemukan.'], 404);
                    }
                    // Pesan bawaan 429 berbahasa Inggris ("Too Many Attempts.");
                    // header Retry-After dipertahankan lewat getHeaders().
                    if ($e->getStatusCode() === 429) {
                        return response()->json(
                            ['message' => 'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.'],
                            429,
                            $e->getHeaders()
                        );
                    }
                    // Pesan bawaan kerangka kerja berbahasa Inggris ("The route ...
                    // could not be found.", "This action is unauthorized."), jadi
                    // diganti per kode status. Isi galatnya tidak ikut diteruskan.
                    $pesanUmum = [
                        401 => 'Silakan masuk dulu.',
                        403 => 'Anda tidak punya akses.',
                        404 => 'Alamat tidak ditemukan.',
                        405 => 'Cara akses ini tidak didukung.',
                        413 => 'Berkas terlalu besar. Perkecil lalu coba lagi.',
                        419 => 'Sesi habis. Muat ulang halaman lalu coba lagi.',
                        503 => 'Layanan sedang dalam perawatan. Coba lagi nanti.',
                    ][$e->getStatusCode()] ?? null;

                    return response()->json(
                        ['message' => $pesanUmum ?? 'Terjadi kesalahan. Coba lagi nanti.'],
                        $e->getStatusCode(),
                        $e->getHeaders()
                    );
                }

                // Galat tak terduga (500). Saat APP_DEBUG menyala, biarkan
                // bawaan Laravel supaya pengembang melihat penyebabnya.
                if (! config('app.debug')
                    && ! $e instanceof \Illuminate\Auth\AuthenticationException
                    && ! $e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                    return response()->json(['message' => 'Terjadi kesalahan di server. Coba lagi nanti.'], 500);
                }
            }
        });
    })
    ->create();
