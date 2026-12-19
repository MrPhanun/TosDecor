<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Perm;
use App\Support\Sales;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One response shape for every staff role:
 *  { cards: [{icon,label,value,money?,hint?,link?}], chart?: {title, bars}, compare?: {...}, panels: [{title, rows:[{primary, secondary?, right?, link?}]}] }
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'dashboard', 'view');

        return response()->json(match ($u->role) {
            Perm::A => $this->admin(),
            Perm::S => $this->seller($u),
            default => $this->executive($u),
        } + ['role' => $u->role, 'season' => Settings::seasonActive()]);
    }

    private function range(string $what): array
    {
        return match ($what) {
            'day' => [today()->toDateString(), today()->toDateString()],
            'week' => [now()->startOfWeek()->toDateString(), today()->toDateString()],
            'month' => [now()->startOfMonth()->toDateString(), today()->toDateString()],
            'year' => [now()->startOfYear()->toDateString(), today()->toDateString()],
        };
    }

    /** this year's New Year period against last year's */
    private function seasonCompare(): array
    {
        $y = Sales::latestSeasonYear();
        [$f1, $t1] = Sales::seasonPeriod($y);
        [$f0, $t0] = Sales::seasonPeriod($y - 1);
        $now = Sales::summary($f1, min($t1, today()->toDateString()));
        $before = Sales::summary($f0, $t0);
        $pct = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
        $units = fn ($f, $t) => (int) DB::table('order_items as i')->joinSub(Sales::orders($f, $t)->select('o.id'), 'o', 'o.id', '=', 'i.order_id')->sum(DB::raw('i.quantity - i.returned_qty'));

        return [
            'title' => "Khmer New Year {$y} vs ".($y - 1).' (1 April – '.date('j F', strtotime($t1)).')',
            'rows' => [
                ['label' => 'Sales', 'now' => $now['sales'], 'before' => $before['sales'], 'change' => $pct($now['sales'], $before['sales']), 'money' => true],
                ['label' => 'Profit', 'now' => $now['profit'], 'before' => $before['profit'], 'change' => $pct($now['profit'], $before['profit']), 'money' => true],
                ['label' => 'Orders', 'now' => $now['orders'], 'before' => $before['orders'], 'change' => $pct($now['orders'], $before['orders'])],
                ['label' => 'Items sold', 'now' => $units($f1, $t1), 'before' => $units($f0, $t0), 'change' => $pct($units($f1, $t1), $units($f0, $t0))],
            ],
            'daily' => collect(Sales::series($f1, $t1))->zip(Sales::series($f0, $t0))->map(fn ($p) => ['label' => $p[0]['label'], 'now' => $p[0]['total'], 'before' => $p[1]['total'] ?? 0])->values(),
        ];
    }

    private function executive(User $u): array
    {
        $s = fn ($r) => Sales::summary(...$this->range($r));
        [$day, $week, $month, $year] = [$s('day'), $s('week'), $s('month'), $s('year')];
        [$mf, $mt] = $this->range('month');
        $low = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereNull('p.deleted_at')->where('v.active', 1)->whereColumn('v.stock', '<=', 'v.reorder_point');

        return [
            'cards' => [
                ['icon' => 'money', 'label' => 'Sales today', 'value' => $day['sales'], 'money' => true, 'hint' => $day['orders'].' orders'],
                ['icon' => 'chart', 'label' => 'Sales this week', 'value' => $week['sales'], 'money' => true, 'hint' => $week['orders'].' orders'],
                ['icon' => 'chart', 'label' => 'Sales this month', 'value' => $month['sales'], 'money' => true, 'hint' => $month['orders'].' orders'],
                ['icon' => 'calendar', 'label' => 'Sales this year', 'value' => $year['sales'], 'money' => true, 'hint' => $year['orders'].' orders'],
                ['icon' => 'award', 'label' => 'Profit this month', 'value' => $month['profit'], 'money' => true, 'hint' => 'Year: $'.number_format($year['profit'], 2)],
                ['icon' => 'check', 'label' => 'Waiting for approval', 'value' => DB::table('approvals')->where('status', 'pending')->count(), 'link' => '#/approvals'],
                ['icon' => 'cart', 'label' => 'New orders to accept', 'value' => DB::table('orders')->where('channel', 'online')->where('status', 'pending')->count(), 'link' => '#/orders'],
                ['icon' => 'box', 'label' => 'Low-stock items', 'value' => (clone $low)->count(), 'link' => '#/inventory'],
            ],
            'chart' => ['title' => 'Sales · last 12 months', 'bars' => Sales::series(now()->subMonths(11)->startOfMonth()->toDateString(), today()->toDateString(), 'month')],
            'compare' => $this->seasonCompare(),
            'panels' => [
                ['title' => 'Top products this month', 'empty' => 'No sales yet this month.', 'rows' => collect(Sales::topProducts($mf, $mt))->map(fn ($p) => ['primary' => $p->product_name, 'secondary' => (int) $p->units.' sold', 'right' => '$'.number_format($p->revenue, 2)])->all()],
                ['title' => 'Top sellers this month', 'empty' => 'No sales yet this month.', 'rows' => collect(Sales::topSellers($mf, $mt))->map(fn ($s) => ['primary' => $s->name, 'secondary' => $s->orders.' orders', 'right' => '$'.number_format($s->sales, 2)])->all()],
                ['title' => 'Low-stock alerts', 'empty' => 'All items are well stocked.', 'rows' => (clone $low)->orderBy('v.stock')->limit(6)->get(['p.name', 'v.sku', 'v.stock', 'v.reorder_point'])
                    ->map(fn ($i) => ['primary' => $i->name, 'secondary' => "{$i->sku} · reorder at {$i->reorder_point}", 'right' => "{$i->stock} left", 'link' => '#/inventory'])->all()],
                ['title' => 'Approval center', 'empty' => 'Nothing waiting.', 'rows' => DB::table('approvals')->where('status', 'pending')->orderBy('id')->limit(6)->get(['type', 'summary'])
                    ->map(fn ($a) => ['primary' => $a->summary, 'secondary' => str_replace('_', ' ', $a->type), 'link' => '#/approvals'])->all()],
            ],
        ];
    }

    private function seller(User $u): array
    {
        $today = Sales::summary(today()->toDateString(), today()->toDateString(), $u->id);
        $month = Sales::summary(now()->startOfMonth()->toDateString(), today()->toDateString(), $u->id);
        $commission = Sales::commission($u, now()->format('Y-m'));
        $pending = DB::table('orders')->where('channel', 'online')->where(fn ($w) => $w->where('seller_id', $u->id)->orWhere(fn ($x) => $x->whereNull('seller_id')->where('status', 'pending')))
            ->whereIn('status', ['pending', 'accepted', 'packed']);

        return [
            'cards' => [
                ['icon' => 'money', 'label' => 'My sales today', 'value' => $today['sales'], 'money' => true, 'hint' => $today['orders'].' orders'],
                ['icon' => 'chart', 'label' => 'My sales this month', 'value' => $month['sales'], 'money' => true, 'hint' => $month['orders'].' orders'],
                ['icon' => 'award', 'label' => 'Commission earned (month)', 'value' => $commission['commission'], 'money' => true, 'hint' => $commission['rate'].'% of $'.number_format($commission['base'], 2), 'link' => '#/commissions'],
                ['icon' => 'cart', 'label' => 'Pending orders', 'value' => (clone $pending)->count(), 'link' => '#/orders'],
                ['icon' => 'chat', 'label' => 'Unread chats', 'value' => DB::table('messages as m')->join('users as c', 'c.id', '=', 'm.sender_id')->where('c.role', Perm::C)->whereNull('m.read_at')->distinct()->count('m.client_id'), 'link' => '#/chat'],
            ],
            'chart' => ['title' => 'My sales · last 14 days', 'bars' => Sales::series(now()->subDays(13)->toDateString(), today()->toDateString(), 'day', $u->id)],
            'panels' => [
                ['title' => 'Orders to process', 'empty' => 'No orders waiting. 🎉', 'rows' => (clone $pending)->orderBy('id')->limit(8)->get(['id', 'order_no', 'status', 'customer_name', 'total'])
                    ->map(fn ($o) => ['primary' => "{$o->order_no} · {$o->customer_name}", 'secondary' => $o->status, 'right' => '$'.number_format($o->total, 2), 'link' => '#/orders?open='.$o->id])->all()],
                ['title' => 'My latest sales', 'empty' => 'No sales yet.', 'rows' => DB::table('orders')->where('seller_id', $u->id)->orderByDesc('id')->limit(6)->get(['order_no', 'channel', 'total', 'created_at'])
                    ->map(fn ($o) => ['primary' => $o->order_no, 'secondary' => ($o->channel === 'pos' ? 'Walk-in' : 'Online').' · '.substr($o->created_at, 0, 16), 'right' => '$'.number_format($o->total, 2)])->all()],
                ['title' => 'Running promotions', 'empty' => 'No promotion is running.', 'rows' => DB::table('promotions')->where('active', 1)->where('starts_at', '<=', now())->where('ends_at', '>=', now())->limit(5)->get(['name', 'type', 'discount_type', 'value', 'ends_at'])
                    ->map(fn ($p) => ['primary' => $p->name, 'secondary' => "{$p->type} · until ".substr($p->ends_at, 0, 16), 'right' => $p->discount_type === 'percent' ? (float) $p->value.'%' : '$'.$p->value])->all()],
            ],
        ];
    }

    private function admin(): array
    {
        $month = Sales::summary(now()->startOfMonth()->toDateString(), today()->toDateString());
        $last = Settings::get('last_backup_at');
        $errors = HealthController::recentErrors(1);

        return [
            'cards' => [
                ['icon' => 'users', 'label' => 'Staff accounts', 'value' => DB::table('users')->where('role', '!=', Perm::C)->whereNull('deleted_at')->count(), 'link' => '#/users'],
                ['icon' => 'heart', 'label' => 'Customers', 'value' => DB::table('users')->where('role', Perm::C)->whereNull('deleted_at')->count()],
                ['icon' => 'money', 'label' => 'Sales this month', 'value' => $month['sales'], 'money' => true],
                ['icon' => 'sparkle', 'label' => 'Season mode', 'value' => Settings::seasonActive() ? 'ON' : 'Off', 'hint' => 'Setting: '.Settings::get('season_mode'), 'link' => '#/season'],
                ['icon' => 'database', 'label' => 'Last backup', 'value' => $last ? substr($last, 0, 10) : 'Never', 'hint' => $last ? substr($last, 11, 5) : 'Run one now', 'link' => '#/backups'],
                ['icon' => 'alert', 'label' => 'Errors (24 h)', 'value' => count($errors), 'hint' => DB::table('failed_jobs')->count().' failed tasks', 'link' => '#/health'],
            ],
            'panels' => [
                ['title' => 'Latest changes (audit trail)', 'empty' => 'No activity yet.', 'rows' => DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->orderByDesc('a.id')->limit(8)->get(['a.action', 'a.entity', 'a.entity_id', 'a.created_at', 'u.name'])
                    ->map(fn ($a) => ['primary' => ($a->name ?? 'System')." {$a->action} {$a->entity}".($a->entity_id ? " #{$a->entity_id}" : ''), 'right' => substr($a->created_at, 5, 11), 'link' => '#/audit-logs'])->all()],
                ['title' => 'Accounts by role', 'rows' => DB::table('users as u')->leftJoin('roles as r', 'r.name', '=', 'u.role')->whereNull('u.deleted_at')->groupBy('u.role', 'r.label')->selectRaw("u.role, r.label, count(*) as n, sum(u.status = 'blocked') as blocked")->get()
                    ->map(fn ($r) => ['primary' => $r->label ?? $r->role, 'secondary' => $r->blocked ? "{$r->blocked} blocked" : null, 'right' => (string) $r->n, 'link' => '#/users'])->all()],
                ['title' => 'Recent errors', 'empty' => 'No errors in the last 24 hours.', 'rows' => array_map(fn ($e) => ['primary' => mb_strimwidth($e['message'], 0, 90, '…'), 'right' => substr($e['time'], 11, 5), 'link' => '#/health'], array_slice($errors, 0, 5))],
            ],
        ];
    }
}
