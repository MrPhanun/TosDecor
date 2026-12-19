<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Perm;
use App\Support\Registry;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One controller for every Registry resource: list (search, filter, sort, paginate, trash, CSV export), show, create, update,
 * delete / restore — with role permissions, row scoping, validation, transactions and the audit trail.
 */
class GenericController extends Controller
{
    private function def(string $res, string $action, Request $request): array
    {
        $def = Registry::get($res) ?? abort(404);
        $user = $request->user();
        $allowed = isset($def['allow']) && ! in_array($action, $def['allow'], true) ? false
            : (! empty($def['owner']) ? $user->role === Perm::C : Perm::can($user, $def['module'] ?? $res, $action));
        abort_unless($allowed, 403, 'You do not have permission to perform this action.');

        return $def + ['alias' => 'x'];
    }

    private function base(array $def, $user, bool $trashed = false): Builder
    {
        $q = isset($def['query']) ? $def['query']() : DB::table($def['table'].' as x')->select('x.*');
        if (! empty($def['soft'])) {
            $trashed ? $q->whereNotNull('x.deleted_at') : $q->whereNull('x.deleted_at');
        }
        if (isset($def['scope'])) {
            $def['scope']($q, $user);
        }

        return $q;
    }

    private function present(array $def, $row): array
    {
        return isset($def['present']) ? $def['present']($row) : (array) $row;
    }

    private function filtered(Request $request, array $def, string $res): Builder
    {
        $user = $request->user();
        $trashed = $request->boolean('trashed') && ! empty($def['soft']) && Perm::can($user, $def['module'] ?? $res, 'delete');
        $q = $this->base($def, $user, $trashed);

        foreach ($def['filters'] ?? [] as $param => $column) {
            if (($v = $request->query($param)) !== null && $v !== '') {
                $q->where($column, $v);
            }
        }
        foreach ($def['custom_filters'] ?? [] as $param => $fn) {
            if (($v = $request->query($param)) !== null && $v !== '') {
                $fn($q, $v);
            }
        }
        if (($term = trim((string) $request->query('q', ''))) !== '' && ! empty($def['search'])) {
            $q->where(function ($w) use ($def, $term) {
                foreach ($def['search'] as $col) {
                    $w->orWhere($col, 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            });
        }

        /* sort: whitelisted expressions, or any real column of the base table */
        $sort = (string) $request->query('sort', '');
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        static $columns = [];
        $columns[$def['table']] ??= Schema::getColumnListing($def['table']);
        if ($sort !== '' && isset($def['sortable'][$sort])) {
            $q->orderByRaw($def['sortable'][$sort].' '.$dir);
        } elseif ($sort !== '' && in_array($sort, $columns[$def['table']], true)) {
            $q->orderBy('x.'.$sort, $dir);
        } else {
            $q->orderByRaw($def['order'] ?? 'x.id desc');
        }

        return $q;
    }

    public function index(Request $request, string $res)
    {
        if ($request->query('export') === 'csv') {
            return $this->export($request, $res);
        }
        $def = $this->def($res, 'view', $request);
        $q = $this->filtered($request, $def, $res);
        $per = min(max(1, (int) $request->query('per_page', $def['per_page'] ?? 15)), $def['max_per_page'] ?? 100);
        $page = $q->paginate($per);
        $page->setCollection($page->getCollection()->map(fn ($r) => $this->present($def, $r)));

        return $page;
    }

    public function export(Request $request, string $res)
    {
        $def = $this->def($res, 'export', $request);
        $rows = $this->filtered($request, $def, $res)->limit(10000)->get()->map(fn ($r) => $this->present($def, $r));
        Audit::log($request->user(), 'exported', $res, null, null, null, $rows->count().' rows');
        $cols = $def['export'] ?? collect($rows->first() ?? [])->keys()->reject(fn ($k) => in_array($k, ['password', 'remember_token', 'deleted_at'], true))->mapWithKeys(fn ($k) => [ucfirst(str_replace('_', ' ', $k)) => $k])->all();

        return Csv::download($res.'-'.now()->format('Ymd-His').'.csv', array_keys($cols), $rows->map(fn ($r) => array_map(fn ($k) => $r[$k] ?? '', array_values($cols)))->all());
    }

    public function show(Request $request, string $res, int $id): array
    {
        $def = $this->def($res, 'view', $request);

        return $this->present($def, $this->base($def, $request->user())->where('x.id', $id)->first() ?? abort(404));
    }

    public function store(Request $request, string $res): JsonResponse
    {
        $def = $this->def($res, 'add', $request);
        $user = $request->user();
        $rules = $def['rules'](null, $user);
        $data = $request->validate($rules);
        if (isset($def['check'])) {
            $def['check']($data, $user, null);
        }
        $data = $this->prepare($def, array_merge($data, isset($def['defaults']) ? $def['defaults']($user, $data, null) : []), $rules);
        $data['created_at'] = $data['updated_at'] = now();

        $id = DB::transaction(function () use ($def, $data, $user) {
            $id = DB::table($def['table'])->insertGetId($data);
            if (isset($def['after'])) {
                $def['after']('created', DB::table($def['table'])->find($id), $user, null);
            }

            return $id;
        });
        Audit::log($user, 'created', $res, $id, null, DB::table($def['table'])->find($id));

        return response()->json($this->present($def, $this->base($def, $user)->where('x.id', $id)->first()), 201);
    }

    public function update(Request $request, string $res, int $id): array
    {
        $def = $this->def($res, 'edit', $request);
        $user = $request->user();
        $this->base($def, $user)->where('x.id', $id)->first() ?? abort(404);          // must be visible to this user
        $old = DB::table($def['table'])->find($id);

        $rules = $def['rules']($old, $user);
        $data = $request->validate($rules);
        if (isset($def['check'])) {
            $def['check']($data, $user, $old);
        }
        $data = $this->prepare($def, array_merge($data, isset($def['defaults']) ? $def['defaults']($user, $data, $old) : []), $rules);
        $data['updated_at'] = now();

        DB::transaction(function () use ($def, $id, $data, $user, $old) {
            DB::table($def['table'])->where('id', $id)->update($data);
            if (isset($def['after'])) {
                $def['after']('updated', DB::table($def['table'])->find($id), $user, $old);
            }
        });
        Audit::log($user, 'updated', $res, $id, $old, DB::table($def['table'])->find($id));

        return $this->present($def, $this->base($def, $user)->where('x.id', $id)->first());
    }

    public function destroy(Request $request, string $res, int $id): JsonResponse
    {
        $def = $this->def($res, 'delete', $request);
        $user = $request->user();
        $this->base($def, $user)->where('x.id', $id)->first() ?? abort(404);
        $old = DB::table($def['table'])->find($id);

        DB::transaction(function () use ($def, $id, $old, $user) {
            ! empty($def['soft'])
                ? DB::table($def['table'])->where('id', $id)->update(['deleted_at' => now()])
                : DB::table($def['table'])->where('id', $id)->delete();
            if (isset($def['after'])) {
                $def['after']('deleted', $old, $user, $old);
            }
        });
        Audit::log($user, 'deleted', $res, $id, $old, null);

        return response()->json(null, 204);
    }

    public function restore(Request $request, string $res, int $id): array
    {
        $def = $this->def($res, 'delete', $request);
        abort_if(empty($def['soft']), 404);
        $this->base($def, $request->user(), true)->where('x.id', $id)->first() ?? abort(404);
        DB::table($def['table'])->where('id', $id)->update(['deleted_at' => null, 'updated_at' => now()]);
        Audit::log($request->user(), 'restored', $res, $id);

        return $this->present($def, $this->base($def, $request->user())->where('x.id', $id)->first());
    }

    /** drop helper-only fields, let empty yes/no fields fall back to the column default, encode arrays */
    private function prepare(array $def, array $data, array $rules): array
    {
        unset($data['id']);
        foreach ($def['strip'] ?? [] as $k) {
            unset($data[$k]);
        }
        foreach ($data as $k => $v) {
            if ($v === null && str_contains(is_array($rules[$k] ?? '') ? implode('|', $rules[$k]) : (string) ($rules[$k] ?? ''), 'boolean')) {
                unset($data[$k]);
                continue;
            }
            if (is_array($v)) {
                $data[$k] = json_encode($v);
            } elseif (is_bool($v)) {
                $data[$k] = (int) $v;
            }
        }

        return $data;
    }
}
