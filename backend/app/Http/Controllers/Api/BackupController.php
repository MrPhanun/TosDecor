<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Backup & restore. Backups are SQL files written by PHP (no mysqldump needed, so it works on shared hosting)
 * into storage/app/backups. A daily backup runs from the scheduler, and as a fallback when an administrator
 * opens the app and the last backup is more than a day old. Restore runs a backup file in one click.
 */
class BackupController extends Controller
{
    private const SKIP = ['personal_access_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'verification_codes'];

    public static function dir(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** write a full backup and keep only the newest N files */
    public static function make(string $kind = 'manual'): string
    {
        $file = self::dir().DIRECTORY_SEPARATOR.'backup-'.now()->format('Y-m-d_His')."-{$kind}.sql";
        $fh = fopen($file, 'w');
        $pdo = DB::connection()->getPdo();
        fwrite($fh, '-- '.Settings::get('shop_name').' backup '.now()->toDateTimeString()."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = array_values((array) $row)[0];
            if (in_array($table, self::SKIP, true)) {
                continue;
            }
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `$table`"))[1];
            fwrite($fh, "DROP TABLE IF EXISTS `$table`;\n$create;\n");
            $buffer = [];
            foreach (DB::table($table)->cursor() as $r) {
                $buffer[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values((array) $r))).')';
                if (count($buffer) === 200) {
                    fwrite($fh, "INSERT INTO `$table` VALUES\n".implode(",\n", $buffer).";\n");
                    $buffer = [];
                }
            }
            if ($buffer) {
                fwrite($fh, "INSERT INTO `$table` VALUES\n".implode(",\n", $buffer).";\n");
            }
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        Settings::set('last_backup_at', now()->toDateTimeString());

        $keep = max(1, (int) Settings::get('backup_keep', '14'));
        $files = glob(self::dir().DIRECTORY_SEPARATOR.'backup-*.sql');
        rsort($files);
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }

        return basename($file);
    }

    /** daily backup without a cron job: called when an administrator opens the dashboard */
    public static function autoIfDue(): void
    {
        $last = Settings::get('last_backup_at');
        if (! $last || now()->diffInHours(\Carbon\Carbon::parse($last)) >= 24) {
            try {
                self::make('auto');
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function path(string $name): string
    {
        abort_unless(preg_match('/^backup-[\w-]+\.sql$/', $name), 404);
        $path = self::dir().DIRECTORY_SEPARATOR.$name;
        abort_unless(is_file($path), 404, 'Backup not found.');

        return $path;
    }

    public function index(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'view');
        self::autoIfDue();
        $files = array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'created_at' => date('Y-m-d H:i:s', filemtime($f)), 'kind' => str_contains($f, '-auto') ? 'auto' : (str_contains($f, '-pre-restore') ? 'before restore' : (str_contains($f, '-uploaded') ? 'uploaded' : 'manual'))],
            glob(self::dir().DIRECTORY_SEPARATOR.'backup-*.sql'));
        usort($files, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return response()->json(['files' => $files, 'last_backup_at' => Settings::get('last_backup_at'), 'keep' => (int) Settings::get('backup_keep', '14'), 'sheet' => ['enabled' => Settings::on('gsheet_enabled') && Settings::get('gsheet_url') !== '', 'last_at' => Settings::get('last_sheet_backup_at')]]);
    }

    public function store(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'add');
        $name = self::make();
        Audit::log($request->user(), 'backup', 'system', null, null, null, $name);

        return response()->json(['name' => $name], 201);
    }

    public function download(Request $request, string $name): BinaryFileResponse
    {
        Perm::check($request->user(), 'backups', 'export');
        Audit::log($request->user(), 'downloaded', 'backup', null, null, null, $name);

        return response()->download($this->path($name), $name, ['Content-Type' => 'application/sql']);
    }

    /** one-click restore; a safety backup of the current data is taken first */
    public function restore(Request $request, string $name): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'edit');
        $path = $this->path($name);
        $safety = self::make('pre-restore');
        $user = $request->user();
        try {
            DB::unprepared(file_get_contents($path));
        } catch (Throwable $e) {
            DB::unprepared(file_get_contents(self::dir().DIRECTORY_SEPARATOR.$safety));
            abort(500, 'Restore failed and the previous data was put back: '.mb_strimwidth($e->getMessage(), 0, 200));
        }
        Settings::set('last_backup_at', now()->toDateTimeString());
        Audit::log(null, 'restored', 'backup', null, null, null, "{$name} restored by {$user->email} (safety copy {$safety})");

        return response()->json(['restored' => $name, 'safety_copy' => $safety]);
    }

    public function destroy(Request $request, string $name): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'delete');
        unlink($this->path($name));
        Audit::log($request->user(), 'deleted', 'backup', null, null, null, $name);

        return response()->json(null, 204);
    }

    /** upload a .sql backup made by this system (from another computer or an older download) and restore it */
    public function upload(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'edit');
        $request->validate(['file' => 'required|file|max:204800']);
        $file = $request->file('file');
        abort_unless(strtolower($file->getClientOriginalExtension()) === 'sql', 422, 'Choose a .sql backup file.');
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 400);
        abort_unless(str_starts_with($head, '-- ') && str_contains($head, 'SET NAMES utf8mb4') && str_contains($head, 'backup'), 422, 'This file is not a backup made by this system.');
        $name = 'backup-'.now()->format('Y-m-d_His').'-uploaded.sql';
        $original = $file->getClientOriginalName();
        $file->move(self::dir(), $name);
        Audit::log($request->user(), 'uploaded', 'backup', null, null, null, "{$name} ({$original})");

        return $this->restore($request, $name);
    }

    /**
     * "Backup to Google Sheet": the key tables (orders, products, stock, customers), one tab each.
     * Password hashes, tokens, 2FA secrets and payment references/details are never included.
     */
    public static function sheetData(): array
    {
        $orders = DB::table('orders as o')->leftJoin('provinces as p', 'p.id', '=', 'o.province_id')->leftJoin('users as s', 's.id', '=', 'o.seller_id')
            ->orderBy('o.id')->get(['o.order_no', 'o.created_at', 'o.channel', 'o.customer_name', 'p.name as province', 's.name as seller', 'o.status', 'o.payment_status', 'o.payment_method',
                'o.subtotal', DB::raw('(o.promo_discount + o.coupon_discount + o.manual_discount + o.points_discount) as discounts'), 'o.delivery_fee', 'o.tax_amount', 'o.total']);
        $products = DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->whereNull('p.deleted_at')
            ->orderBy('p.id')->get(['p.id', 'p.name', 'p.name_km', 'c.name as category', 'b.name as brand', 'p.status', 'p.is_kny_special', 'p.created_at']);
        $stock = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereNull('p.deleted_at')->orderBy('v.sku')
            ->get(['v.sku', 'v.barcode', 'p.name', 'v.size', 'v.color', 'v.cost_price', 'v.price', 'v.sale_price', 'v.stock', 'v.reorder_point', DB::raw('round(v.stock * v.cost_price, 2) as stock_value'), 'v.active']);
        $customers = DB::table('users as u')->where('u.role', 'client')->whereNull('u.deleted_at')->orderBy('u.id')
            ->get(['u.id', 'u.name', 'u.email', 'u.phone', 'u.status', 'u.created_at',
                DB::raw("(select count(*) from orders o where o.customer_id = u.id and o.status <> 'cancelled') as orders"),
                DB::raw("(select coalesce(sum(total), 0) from orders o where o.customer_id = u.id and o.status not in ('cancelled', 'returned')) as spent"),
                DB::raw('(select coalesce(sum(points), 0) from loyalty_points l where l.user_id = u.id) as points')]);
        // numbers stay numbers in the sheet; codes with a leading zero (phones, barcodes) stay text
        $cell = fn ($v) => $v === null ? '' : (is_numeric($v) && ! preg_match('/^(0\d|\+|\d{11,})/', (string) $v) ? $v + 0 : (string) $v);
        $tab = fn (array $cols, $rows) => ['columns' => $cols, 'rows' => $rows->map(fn ($r) => array_map($cell, array_values((array) $r)))->all()];

        return [
            'Orders' => $tab(['Order no', 'Date', 'Channel', 'Customer', 'Province', 'Seller', 'Status', 'Payment status', 'Payment method', 'Subtotal', 'Discounts', 'Delivery', 'Tax', 'Total'], $orders),
            'Products' => $tab(['ID', 'Name', 'Name (Khmer)', 'Category', 'Brand', 'Status', 'KNY special', 'Created'], $products),
            'Stock' => $tab(['SKU', 'Barcode', 'Product', 'Size', 'Colour', 'Cost', 'Price', 'Sale price', 'Stock', 'Reorder point', 'Stock value', 'Active'], $stock),
            'Customers' => $tab(['ID', 'Name', 'Email', 'Phone', 'Status', 'Joined', 'Orders', 'Spent', 'Points'], $customers),
        ];
    }

    public function sheet(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'backups', 'export');
        $url = (string) Settings::get('gsheet_url');
        abort_unless(Settings::on('gsheet_enabled') && $url !== '', 422, 'Turn on Google Sheet backup and paste the Apps Script web app URL under Integrations first.');
        abort_unless((bool) preg_match('#^https://script\.google(usercontent)?\.com/#', $url), 422, 'The Google Sheet URL must be an Apps Script web app URL (https://script.google.com/macros/s/…/exec).');
        $sheets = self::sheetData();
        try {
            $res = Http::timeout(90)->acceptJson()->post($url, ['token' => (string) Settings::get('gsheet_token'), 'shop' => Settings::get('shop_name'), 'sent_at' => now()->toDateTimeString(), 'sheets' => $sheets]);
            $body = $res->json();
        } catch (Throwable $e) {
            abort(502, 'Could not reach Google: '.mb_strimwidth($e->getMessage(), 0, 160));
        }
        $why = is_array($body) ? (string) ($body['error'] ?? 'unexpected reply')
            : "Google answered with a web page (HTTP {$res->status()}) instead of the script's reply. Check that the URL is the web app URL ending in /exec and that the deployment's access is \"Anyone\".";
        abort_unless($res->successful() && is_array($body) && ($body['ok'] ?? false), 502, 'Google Sheet did not accept the backup: '.$why);
        $counts = array_map(fn ($t) => count($t['rows']), $sheets);
        Settings::set('last_sheet_backup_at', now()->toDateTimeString());
        Audit::log($request->user(), 'exported', 'google-sheet', null, null, null, json_encode($counts));

        return response()->json(['ok' => true, 'counts' => $counts, 'sheet_url' => $body['url'] ?? null]);
    }
}
