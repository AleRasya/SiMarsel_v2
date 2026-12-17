<?php

use App\Exceptions\MarkazApiException;
use App\Exceptions\MarkazManualDispatchException;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RejectNullBytes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ValidateCsrfToken::class,
        ]);
        $middleware->api(append: [EnsureAccountIsActive::class]);
        $middleware->web(append: [EnsureAccountIsActive::class]);
        $middleware->prepend([AddSecurityHeaders::class, RejectNullBytes::class]);
        // Run active-account check before model binding, authorization, and throttling; run auth/policy before throttling.
        $middleware->priority([
            HandlePrecognitiveRequests::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            AuthenticatesSessions::class,
            EnsureAccountIsActive::class,
            SubstituteBindings::class,
            Authorize::class,
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
        ]);

        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login'),
        );
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token']);
        $exceptions->render(function (MarkazManualDispatchException $exception, Request $request) {
            if ($request->is('api/markaz/*')) {
                return response()->json(['code' => 'markaz_manual_dispatch_error', 'request_id' => $exception->requestId,
                    'message' => 'Permintaan #'.$exception->requestId.' sudah tersimpan, tetapi pengantrean belum berhasil. Periksa daftar permintaan; sistem akan mencoba pengantrean kembali.'], 503);
            }
        });
        $exceptions->render(function (MarkazApiException $e, Request $request) {
            if ($request->is('api/markaz/*')) {
                $busy = in_array($e->reason, ['local_rate_limit', 'request_busy', 'token_update_busy'], true) || $e->httpStatus === 429;
                $message = match ($e->reason) {
                    'invalid_base_url', 'invalid_execution_configuration' => 'Integrasi Markaz belum dikonfigurasi. Hubungi pengelola sistem.',
                    'invalid_json', 'invalid_envelope', 'invalid_downloader' => 'Respons Markaz belum sesuai kontrak. Token aktif belum diubah.',
                    default => $busy ? 'Markaz sedang sibuk. Tunggu sebentar lalu coba lagi.' : 'Tidak dapat mengecek koneksi Markaz. Token aktif belum diubah. Coba lagi.',
                };

                return response()->json(['message' => $message, 'code' => 'markaz_connection_error'], $busy ? 429 : 503)
                    ->header('Retry-After', (string) ($e->retryAfterSeconds ?? 30));
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Silakan login terlebih dahulu.'], 401);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                $message = $e->getMessage();

                if ($message === '' || $message === 'This action is unauthorized.') {
                    $message = 'Anda tidak memiliki akses untuk melakukan aksi ini.';
                }

                return response()->json(['message' => $message], 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Data tidak ditemukan.'], 404);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                $headers = $e->getHeaders();
                $retryAfter = max(1, (int) ($headers['Retry-After'] ?? $headers['retry-after'] ?? 60));

                return response()
                    ->json(['message' => "Terlalu banyak permintaan. Coba lagi dalam {$retryAfter} detik."], 429)
                    ->withHeaders($headers);
            }
        });
    })->create();
