<?php

use App\Http\Controllers\DiagnosticsController;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Stateless (tanpa session/cookie) agar tetap bisa diakses saat DB/session bermasalah.
            Route::get('/diagnosa', DiagnosticsController::class)->name('diagnostics');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

/*
|--------------------------------------------------------------------------
| Lingkungan serverless (Vercel): filesystem proyek bersifat read-only,
| hanya /tmp yang bisa ditulis. Pindahkan storage dan cache framework ke
| /tmp agar compile Blade, session file, cache, dan log tidak gagal 500.
|--------------------------------------------------------------------------
*/
$vercelFlag = $_SERVER['VERCEL'] ?? $_ENV['VERCEL'] ?? getenv('VERCEL');
$onVercel = filter_var($vercelFlag, FILTER_VALIDATE_BOOLEAN);
$projectStorage = dirname(__DIR__).'/storage';

if ($onVercel || (is_dir('/tmp') && ! is_writable($projectStorage))) {
    $storagePath = '/tmp/storage';
    $bootstrapCache = '/tmp/bootstrap/cache';

    foreach ([
        $storagePath.'/app/public',
        $storagePath.'/framework/cache/data',
        $storagePath.'/framework/sessions',
        $storagePath.'/framework/views',
        $storagePath.'/logs',
        $bootstrapCache,
    ] as $directory) {
        if (! is_dir($directory)) {
            @mkdir($directory, 0777, true);
        }
    }

    $app->useStoragePath($storagePath);

    foreach ([
        'APP_SERVICES_CACHE' => $bootstrapCache.'/services.php',
        'APP_PACKAGES_CACHE' => $bootstrapCache.'/packages.php',
        'APP_CONFIG_CACHE' => $bootstrapCache.'/config.php',
        'APP_ROUTES_CACHE' => $bootstrapCache.'/routes-v7.php',
        'APP_EVENTS_CACHE' => $bootstrapCache.'/events.php',
        'VIEW_COMPILED_PATH' => $storagePath.'/framework/views',
    ] as $key => $value) {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    // Wajib agar error muncul di Vercel Runtime Logs (bukan file yang hilang saat cold start).
    if (! getenv('LOG_CHANNEL') && ! isset($_ENV['LOG_CHANNEL']) && ! isset($_SERVER['LOG_CHANNEL'])) {
        $_ENV['LOG_CHANNEL'] = 'stderr';
    }
}

return $app;