<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** System health: recent errors from the log, storage use, failed tasks (email / Telegram / SMS that could not be delivered). */
class HealthController extends Controller
{
    /** ERROR / CRITICAL entries of laravel.log from the last N days (reads only the end of the file) */
    public static function recentErrors(int $days = 7, int $max = 100): array
    {
        $file = storage_path('logs/laravel.log');
        if (! is_file($file)) {
            return [];
        }
        $size = filesize($file);
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - 1024 * 1024));                 // last 1 MB is plenty
        $text = stream_get_contents($fh);
        fclose($fh);
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $text, $m, PREG_SET_ORDER);
        $since = now()->subDays($days)->toDateTimeString();
        $out = [];
        foreach (array_reverse($m) as $e) {
            if ($e[1] < $since) {
                break;
            }
            $out[] = ['time' => $e[1], 'level' => $e[2], 'message' => mb_strimwidth(preg_replace('/ \{"exception".*$/', '', $e[3]), 0, 400, '…')];
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    private static function dirSize(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }
        $size = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $size += $f->getSize();
        }

        return $size;
    }

    public function show(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'health', 'view');
        $db = DB::selectOne('select coalesce(sum(data_length + index_length),0) as bytes from information_schema.tables where table_schema = database()');
        $tables = DB::select('select table_name as name, table_rows as row_count, (data_length + index_length) as bytes from information_schema.tables where table_schema = database() order by (data_length + index_length) desc limit 8');
        $uploads = config('filesystems.disks.uploads.root');

        return response()->json([
            'errors' => self::recentErrors(),
            'failed' => DB::table('failed_jobs')->orderByDesc('id')->limit(50)->get(['id', 'connection', 'queue', 'payload', 'exception', 'failed_at']),
            'storage' => [
                'database' => (int) $db->bytes, 'uploads' => self::dirSize($uploads), 'backups' => self::dirSize(BackupController::dir()),
                'logs' => is_file(storage_path('logs/laravel.log')) ? filesize(storage_path('logs/laravel.log')) : 0,
                'disk_free' => (int) @disk_free_space(storage_path()), 'disk_total' => (int) @disk_total_space(storage_path()), 'tables' => $tables,
            ],
            'app' => ['php' => PHP_VERSION, 'laravel' => app()->version(), 'env' => app()->environment(), 'debug' => (bool) config('app.debug'),
                'mail' => config('mail.default'), 'last_backup_at' => Settings::get('last_backup_at'), 'time' => now()->toDateTimeString(), 'timezone' => config('app.timezone')],
        ]);
    }

    public function clearFailed(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'health', 'edit');
        $n = DB::table('failed_jobs')->delete();
        Audit::log($request->user(), 'cleared', 'failed_jobs', null, null, null, "{$n} failed tasks");

        return response()->json(['cleared' => $n]);
    }
}
