<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminDeveloperToolsService
{
    /**
     * Daftar aksi Artisan yang diizinkan secara ketat (tanpa perintah destruktif).
     *
     * @var array<string, array{label: string, command: string, params: array<string, mixed>, description: string, category: string, icon: string, confirm?: string}>
     */
    public const ACTIONS = [
        'optimize_clear' => [
            'label' => 'Bersihkan Semua Cache',
            'command' => 'optimize:clear',
            'params' => [],
            'description' => 'Menghapus cache config, route, view, event, dan cache aplikasi.',
            'category' => 'cache',
            'icon' => 'fa-broom',
        ],
        'optimize' => [
            'label' => 'Optimasi & Cache Produksi',
            'command' => 'optimize',
            'params' => [],
            'description' => 'Membuat cache config, route, dan view agar respon website lebih cepat.',
            'category' => 'cache',
            'icon' => 'fa-bolt',
            'confirm' => 'Jalankan optimize (cache config, route, dan view) sekarang?',
        ],
        'view_clear' => [
            'label' => 'Clear View Cache',
            'command' => 'view:clear',
            'params' => [],
            'description' => 'Menghapus hasil kompilasi Blade templates.',
            'category' => 'cache',
            'icon' => 'fa-file-code',
        ],
        'migrate' => [
            'label' => 'Jalankan Migrasi DB',
            'command' => 'migrate',
            'params' => ['--force' => true],
            'description' => 'Menjalankan file migrasi database terbaru secara aman (tanpa menghapus data).',
            'category' => 'database',
            'icon' => 'fa-database',
            'confirm' => 'Jalankan php artisan migrate --force pada database aktif?',
        ],
        'storage_link' => [
            'label' => 'Sinkronkan Storage Link',
            'command' => 'storage:link',
            'params' => [],
            'description' => 'Membuat/memastikan symlink public/storage ke storage/app/public.',
            'category' => 'storage',
            'icon' => 'fa-link',
        ],
        'queue_restart' => [
            'label' => 'Restart Queue Worker',
            'command' => 'queue:restart',
            'params' => [],
            'description' => 'Memberi sinyal restart aman ke worker queue:work agar memuat kode terbaru.',
            'category' => 'maintenance',
            'icon' => 'fa-rotate',
        ],
        'expire_bookings' => [
            'label' => 'Bersihkan Booking Kedaluwarsa',
            'command' => 'bookings:expire-pending',
            'params' => [],
            'description' => 'Membatalkan otomatis booking pending yang sudah melewati batas waktu bayar.',
            'category' => 'maintenance',
            'icon' => 'fa-clock-rotate-left',
        ],
        'sweep_temp' => [
            'label' => 'Bersihkan File Sementara',
            'command' => 'files:sweep-temp',
            'params' => [],
            'description' => 'Menghapus file upload sementara yang sudah kadaluwarsa di disk private.',
            'category' => 'maintenance',
            'icon' => 'fa-trash-can-arrow-up',
        ],
    ];

    /**
     * Kembalikan daftar definisi aksi untuk UI panel admin.
     *
     * @return array<string, array<string, mixed>>
     */
    public function actions(): array
    {
        return self::ACTIONS;
    }

    /**
     * Kumpulkan informasi diagnostik runtime (read-only).
     *
     * @return array<string, mixed>
     */
    public function diagnostics(): array
    {
        $jobsCount = null;
        $failedJobsCount = null;
        try {
            $jobsCount = DB::table('jobs')->count();
            $failedJobsCount = DB::table('failed_jobs')->count();
        } catch (Throwable $e) {
            // Abaikan bila tabel antrean belum tersedia
        }

        $opcacheEnabled = function_exists('opcache_get_status') && @opcache_get_status() !== false;

        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_env' => (string) config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'queue_driver' => (string) config('queue.default'),
            'cache_driver' => (string) config('cache.default'),
            'session_driver' => (string) config('session.driver'),
            'opcache_enabled' => $opcacheEnabled,
            'storage_linked' => is_link(public_path('storage')) || is_dir(public_path('storage')),
            'config_cached' => app()->configurationIsCached(),
            'routes_cached' => app()->routesAreCached(),
            'jobs_count' => $jobsCount,
            'failed_jobs_count' => $failedJobsCount,
        ];
    }

    /**
     * Jalankan salah satu aksi Artisan yang terdaftar dalam allowlist.
     *
     * @return array{success: bool, label: string, command: string, message: string, output: string}
     */
    public function run(string $actionKey, ?int $adminId = null): array
    {
        $definition = self::ACTIONS[$actionKey] ?? null;
        if (!$definition) {
            return [
                'success' => false,
                'label' => $actionKey,
                'command' => '',
                'message' => 'Perintah Developer Tools tidak dikenali atau tidak diizinkan.',
                'output' => '',
            ];
        }

        try {
            $exitCode = Artisan::call($definition['command'], $definition['params']);
            $output = trim(Artisan::output());

            Log::info('Admin menjalankan Developer Tools Artisan.', [
                'admin_id' => $adminId,
                'action' => $actionKey,
                'command' => $definition['command'],
                'exit_code' => $exitCode,
            ]);

            if ($exitCode !== 0) {
                return [
                    'success' => false,
                    'label' => $definition['label'],
                    'command' => $definition['command'],
                    'message' => "Perintah {$definition['label']} selesai dengan kode keluar {$exitCode}.",
                    'output' => $output !== '' ? $output : "(Exit code: {$exitCode})",
                ];
            }

            return [
                'success' => true,
                'label' => $definition['label'],
                'command' => $definition['command'],
                'message' => "{$definition['label']} (`php artisan {$definition['command']}`) berhasil dijalankan.",
                'output' => $output !== '' ? $output : 'Selesai tanpa output tambahan.',
            ];
        } catch (Throwable $e) {
            Log::warning('Eksekusi Developer Tools Artisan gagal.', [
                'admin_id' => $adminId,
                'action' => $actionKey,
                'command' => $definition['command'],
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'label' => $definition['label'],
                'command' => $definition['command'],
                'message' => "Gagal menjalankan {$definition['label']}: {$e->getMessage()}",
                'output' => $e->getMessage(),
            ];
        }
    }
}
