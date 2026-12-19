<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** id / label lists that feed <select> inputs on staff screens. */
class LookupController extends Controller
{
    public function __invoke(Request $request, string $name): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $rows = match ($name) {
            'categories' => DB::table('categories')->whereNull('deleted_at')->orderBy('sort')->orderBy('name')->get(['id', DB::raw("concat(name, coalesce(concat(' · ', name_km), '')) as label")]),
            'brands' => DB::table('brands')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name as label']),
            'units' => DB::table('units')->orderBy('name')->get(['id', DB::raw("concat(name, ' (', short, ')') as label")]),
            'suppliers' => DB::table('suppliers')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name as label']),
            'couriers' => DB::table('couriers')->where('active', 1)->orderBy('name')->get(['id', DB::raw("concat(name, coalesce(concat(' — ', company), '')) as label")]),
            'provinces' => DB::table('provinces')->orderBy('name')->get(['id', 'name as label']),
            'delivery-zones' => DB::table('delivery_zones')->orderBy('name')->get(['id', 'name as label']),
            'sellers' => DB::table('users')->where('role', Perm::S)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name as label']),
            'staff' => DB::table('users')->where('role', '!=', Perm::C)->whereNull('deleted_at')->orderBy('name')->get(['id', DB::raw("concat(name, ' (', role, ')') as label")]),
            'roles' => DB::table('roles')->orderBy('id')->get(['name as id', 'label']),
            'products' => DB::table('products')->whereNull('deleted_at')->where('status', 'active')->orderBy('name')->get(['id', 'name as label']),
            default => abort(404),
        };

        return response()->json($rows);
    }
}
