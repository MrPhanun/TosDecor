<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Role permissions: what each role may view, add, edit, delete or export, per module.
 * Defaults live here; the Administrator edits them in User & role management (stored in roles.permissions).
 * The administrator role always has every permission so it can never lock itself out.
 */
class Perm
{
    public const A = 'administrator', M = 'manager', S = 'seller', C = 'client';
    public const STAFF = [self::A, self::M, self::S];
    public const ACTIONS = ['view', 'add', 'edit', 'delete', 'export'];

    /** module => [label, group, [role => actions]] */
    public static function modules(): array
    {
        $all = self::ACTIONS;
        $ro = ['view', 'export'];

        return [
            'dashboard' => ['Dashboard', 'General', [self::M => ['view'], self::S => ['view']]],
            /* administration */
            'users' => ['Users & accounts', 'Administration', [self::M => ['view']]],
            'roles' => ['Roles & permissions', 'Administration', []],
            'settings' => ['System settings', 'Administration', []],
            'season' => ['Season mode', 'Administration', []],
            'design' => ['Design & theme', 'Administration', []],
            'security' => ['Security center', 'Administration', []],
            'audit-logs' => ['Audit trail', 'Administration', [self::M => ['view']]],
            'backups' => ['Backup & restore', 'Administration', []],
            'integrations' => ['Integrations', 'Administration', []],
            'health' => ['System health', 'Administration', []],
            'contents' => ['Content management', 'Administration', [self::M => ['view']]],
            /* master data */
            'categories' => ['Categories', 'Master data', [self::M => ['view'], self::S => ['view']]],
            'brands' => ['Brands', 'Master data', [self::M => ['view'], self::S => ['view']]],
            'units' => ['Units', 'Master data', [self::M => ['view'], self::S => ['view']]],
            'provinces' => ['Provinces & delivery fees', 'Master data', [self::M => ['view']]],
            'delivery-zones' => ['Delivery zones', 'Master data', [self::M => ['view']]],
            'payment-methods' => ['Payment methods', 'Master data', [self::M => ['view']]],
            /* catalogue & stock */
            'products' => ['Products', 'Catalogue & stock', [self::M => $all, self::S => ['view', 'add', 'edit']]],
            'inventory' => ['Inventory & stock movements', 'Catalogue & stock', [self::M => $ro, self::S => ['view']]],
            'stock-adjustments' => ['Stock adjustments & counts', 'Catalogue & stock', [self::M => ['view', 'add', 'export'], self::S => ['view', 'add']]],
            'stock-requests' => ['Stock requests', 'Catalogue & stock', [self::M => ['view', 'edit', 'delete', 'export'], self::S => ['view', 'add']]],
            'suppliers' => ['Suppliers', 'Catalogue & stock', [self::M => $all]],
            'purchase-orders' => ['Purchase orders & receiving', 'Catalogue & stock', [self::M => $all]],
            /* sales */
            'approvals' => ['Approval center', 'Sales', [self::M => ['view', 'edit']]],
            'coupons' => ['Coupons', 'Sales', [self::M => $all, self::S => ['view']]],
            'promotions' => ['Season discounts, bundles & flash sales', 'Sales', [self::M => $all, self::S => ['view']]],
            'orders' => ['Orders', 'Sales', [self::M => ['view', 'edit', 'export'], self::S => ['view', 'edit']]],
            'order-control' => ['Assign orders, see all orders, cancel', 'Sales', [self::M => ['view', 'edit']]],
            'pos' => ['POS (walk-in sales)', 'Sales', [self::M => ['view', 'add'], self::S => ['view', 'add']]],
            'returns' => ['Returns & refunds', 'Sales', [self::M => ['view', 'edit', 'export'], self::S => ['view', 'edit']]],
            'deliveries' => ['Deliveries', 'Sales', [self::M => ['view', 'add', 'edit', 'export'], self::S => ['view']]],
            'couriers' => ['Couriers', 'Sales', [self::M => $all]],
            'cash-closings' => ['Daily cash closing', 'Sales', [self::M => $ro, self::S => ['view', 'add']]],
            'chat' => ['Customer chat', 'Sales', [self::M => ['view', 'add'], self::S => ['view', 'add']]],
            'reviews' => ['Reviews moderation', 'Sales', [self::M => ['view', 'edit', 'delete']]],
            'customers' => ['Customers', 'Sales', [self::M => $ro, self::S => ['view']]],
            /* insight */
            'reports' => ['Reports', 'Insight', [self::M => $ro]],
            'forecast' => ['Sales forecast', 'Insight', [self::M => $ro]],
            'commissions' => ['Commission & performance', 'Insight', [self::M => $ro, self::S => ['view']]],
        ];
    }

    public static function defaults(string $role): array
    {
        return collect(self::modules())->map(fn ($m) => $m[2][$role] ?? [])->filter()->all();
    }

    private static array $memo = [];

    /** permission map of a role: module => actions */
    public static function of(string $role): array
    {
        if ($role === self::A) {
            return collect(self::modules())->map(fn () => self::ACTIONS)->all();
        }

        return self::$memo[$role] ??= (function () use ($role) {
            $stored = DB::table('roles')->where('name', $role)->value('permissions');

            return $stored ? (json_decode($stored, true) ?: []) : self::defaults($role);
        })();
    }

    public static function forget(): void
    {
        self::$memo = [];
    }

    public static function can(?User $user, string $module, string $action = 'view'): bool
    {
        return $user !== null && in_array($action, self::of($user->role)[$module] ?? [], true);
    }

    /** abort with 403 unless allowed */
    public static function check(?User $user, string $module, string $action = 'view'): void
    {
        if (! self::can($user, $module, $action)) {
            abort(403, 'You do not have permission to perform this action.');
        }
    }

    public static function isStaff(?User $user): bool
    {
        return $user !== null && $user->role !== self::C;
    }
}
