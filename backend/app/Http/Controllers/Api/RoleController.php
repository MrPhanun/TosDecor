<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Role permission matrix: for each role and module, which of view / add / edit / delete / export are allowed. */
class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'roles', 'view');
        $roles = DB::table('roles')->orderBy('id')->get()->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'label' => $r->label, 'label_km' => $r->label_km, 'locked' => $r->name === Perm::A, 'editable' => ! in_array($r->name, [Perm::A, Perm::C], true),
            'users' => DB::table('users')->where('role', $r->name)->whereNull('deleted_at')->count(), 'permissions' => Perm::of($r->name),
        ]);

        return response()->json([
            'roles' => $roles, 'actions' => Perm::ACTIONS,
            'modules' => collect(Perm::modules())->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'group' => $m[1]])->values(),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'roles', 'edit');
        $role = DB::table('roles')->find($id) ?? abort(404);
        abort_if(in_array($role->name, [Perm::A, Perm::C], true), 422, $role->name === Perm::A ? 'The Administrator always has every permission.' : 'Client permissions are fixed: clients only see their own account, cart and orders.');
        $modules = array_keys(Perm::modules());
        $data = $request->validate(['permissions' => 'present|array', 'permissions.*' => 'array', 'permissions.*.*' => 'in:'.implode(',', Perm::ACTIONS)]);
        $clean = [];
        foreach ($data['permissions'] as $module => $actions) {
            if (in_array($module, $modules, true) && $actions) {
                $actions = array_values(array_unique($actions));
                if (array_diff($actions, ['view']) && ! in_array('view', $actions, true)) {
                    $actions[] = 'view';                          // any other right implies seeing the screen
                }
                $clean[$module] = $actions;
            }
        }
        $old = Perm::of($role->name);
        DB::table('roles')->where('id', $id)->update(['permissions' => json_encode($clean), 'updated_at' => now()]);
        Perm::forget();
        Audit::log($request->user(), 'updated', 'roles', $id, ['permissions' => $old], ['permissions' => $clean], "Permissions of {$role->label}");

        return response()->json(['permissions' => Perm::of($role->name)]);
    }

    public function reset(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'roles', 'edit');
        $role = DB::table('roles')->find($id) ?? abort(404);
        abort_if(in_array($role->name, [Perm::A, Perm::C], true), 422, 'This role cannot be changed.');
        DB::table('roles')->where('id', $id)->update(['permissions' => json_encode(Perm::defaults($role->name)), 'updated_at' => now()]);
        Perm::forget();
        Audit::log($request->user(), 'reset', 'roles', $id, null, null, "Permissions of {$role->label} reset to defaults");

        return response()->json(['permissions' => Perm::of($role->name)]);
    }
}
