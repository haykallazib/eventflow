<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Endpoint diagnostik stateless untuk lingkungan serverless (mis. Vercel).
 * Hanya aktif bila env DIAGNOSTIC_TOKEN diisi dan cocok dengan ?token=...
 * Dipakai untuk melihat akar error 500 (koneksi DB, tabel hilang, path storage).
 */
class DiagnosticsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) env('DIAGNOSTIC_TOKEN');

        abort_unless(
            $expected !== '' && hash_equals($expected, (string) $request->query('token')),
            404
        );

        $compiled = (string) config('view.compiled');

        return response()->json([
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'app' => [
                'env' => config('app.env'),
                'debug' => config('app.debug'),
                'url' => config('app.url'),
                'key_set' => filled(config('app.key')),
                'locale' => config('app.locale'),
            ],
            'paths' => [
                'storage' => storage_path(),
                'storage_writable' => is_writable(storage_path()),
                'view_compiled' => $compiled,
                'view_compiled_writable' => $compiled !== '' && is_dir($compiled) && is_writable($compiled),
            ],
            'drivers' => [
                'session' => config('session.driver'),
                'cache' => config('cache.default'),
                'queue' => config('queue.default'),
                'database' => config('database.default'),
            ],
            'database' => $this->databaseReport(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function databaseReport(): array
    {
        $connection = config('database.default');

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return [
                'connection' => $connection,
                'connected' => false,
                'error' => $e->getMessage(),
            ];
        }

        $report = [
            'connection' => $connection,
            'connected' => true,
        ];

        $required = ['users', 'sessions', 'cache', 'cache_locks'];

        try {
            $report['missing_tables'] = array_values(array_filter(
                $required,
                fn (string $table): bool => ! Schema::hasTable($table),
            ));

            if (Schema::hasTable('users')) {
                $report['users_count'] = DB::table('users')->count();
            }
        } catch (Throwable $e) {
            $report['schema_error'] = $e->getMessage();
        }

        return $report;
    }
}
