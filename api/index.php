<?php

// Lingkungan Vercel bersifat read-only kecuali /tmp. Siapkan folder writable
// lebih awal (sebelum Laravel boot) agar cache, view, session, dan log aman.
$tmpDirs = [
    '/tmp/storage/app/public',
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
    '/tmp/bootstrap/cache',
];

foreach ($tmpDirs as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

$tmpEnv = [
    'APP_SERVICES_CACHE' => '/tmp/bootstrap/cache/services.php',
    'APP_PACKAGES_CACHE' => '/tmp/bootstrap/cache/packages.php',
    'APP_CONFIG_CACHE' => '/tmp/bootstrap/cache/config.php',
    'APP_ROUTES_CACHE' => '/tmp/bootstrap/cache/routes-v7.php',
    'APP_EVENTS_CACHE' => '/tmp/bootstrap/cache/events.php',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
];

foreach ($tmpEnv as $key => $value) {
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

// Tampilkan error di Vercel Runtime Logs bila channel belum diatur.
if (! getenv('LOG_CHANNEL') && ! isset($_ENV['LOG_CHANNEL']) && ! isset($_SERVER['LOG_CHANNEL'])) {
    $_ENV['LOG_CHANNEL'] = 'stderr';
}

require __DIR__ . '/../public/index.php';
