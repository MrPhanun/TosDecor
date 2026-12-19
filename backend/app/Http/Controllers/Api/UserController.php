<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Accounts: create, edit, block / unblock, delete (soft, restorable) — any role. */
class UserController extends Controller
{
    private function present(User $u): array
    {
        return $u->only(['id', 'name', 'email', 'phone', 'role', 'status', 'commission_rate', 'two_factor_enabled', 'language']) + [
            'role_label' => DB::table('roles')->where('name', $u->role)->value('label') ?? $u->role,
            'verified' => $u->email_verified_at !== null || $u->phone_verified_at !== null,
            'locked' => $u->locked_until && $u->locked_until->isFuture(),
            'last_login_at' => $u->last_login_at?->format('Y-m-d H:i:s'), 'created_at' => $u->created_at?->format('Y-m-d H:i:s'), 'deleted_at' => $u->deleted_at?->format('Y-m-d H:i:s'),
            'sessions' => $u->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
        ];
    }

    public function index(Request $request)
    {
        $export = $request->query('export') === 'csv';
        Perm::check($request->user(), 'users', $export ? 'export' : 'view');
        $q = User::query();
        if ($request->boolean('trashed') && Perm::can($request->user(), 'users', 'delete')) {
            $q->onlyTrashed();
        }
        foreach (['role', 'status'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('email', 'like', "%$t%")->orWhere('phone', 'like', "%$t%"));
        }
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        in_array($request->query('sort'), ['name', 'email', 'role', 'last_login_at', 'created_at'], true) ? $q->orderBy($request->query('sort'), $dir) : $q->orderByRaw("role = 'client', id desc");

        if ($export) {
            Audit::log($request->user(), 'exported', 'users');

            return Csv::download('users-'.now()->format('Ymd').'.csv', ['Name', 'Email', 'Phone', 'Role', 'Status', 'Last sign-in', 'Created'],
                $q->get()->map(fn ($u) => [$u->name, $u->email, $u->phone, $u->role, $u->status, $u->last_login_at, $u->created_at]));
        }
        $page = $q->paginate(15);
        $page->setCollection($page->getCollection()->map(fn ($u) => $this->present($u)));

        return $page;
    }

    private function rules(?User $u): array
    {
        return [
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($u?->id)],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/', Rule::unique('users', 'phone')->ignore($u?->id)],
            'role' => 'required|exists:roles,name', 'status' => 'required|in:active,blocked',
            'password' => [$u ? 'nullable' : 'required', Settings::passwordRule()],
            'commission_rate' => 'nullable|numeric|min:0|max:50', 'language' => 'nullable|in:en,km',
        ];
    }

    public function store(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'users', 'add');
        $data = $request->validate($this->rules(null));
        $data['phone'] = isset($data['phone']) ? preg_replace('/[^0-9+]/', '', $data['phone']) : null;
        $u = User::create($data + ['email_verified_at' => now()]);      // created by staff = trusted address
        Audit::log($request->user(), 'created', 'users', $u->id, null, $u->only(['name', 'email', 'role', 'status']));

        return response()->json($this->present($u), 201);
    }

    public function update(Request $request, int $id): array
    {
        Perm::check($request->user(), 'users', 'edit');
        $u = User::findOrFail($id);
        $data = $request->validate($this->rules($u));
        if ($u->id === $request->user()->id && ($data['role'] !== $u->role || $data['status'] !== 'active')) {
            abort(422, 'You cannot change your own role or block your own account.');
        }
        if ($u->role === Perm::A && $data['role'] !== Perm::A && User::where('role', Perm::A)->where('status', 'active')->count() <= 1) {
            abort(422, 'Keep at least one active Administrator.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $data['phone'] = isset($data['phone']) ? preg_replace('/[^0-9+]/', '', $data['phone']) : null;
        $old = $u->only(array_keys($data));
        $u->update($data);
        if ($u->status === 'blocked' || isset($data['password']) || $old['role'] !== $u->role) {
            $u->tokens()->delete();                               // blocked / new password / new role: sign out everywhere
        }
        Audit::log($request->user(), $old['status'] !== $u->status ? ($u->status === 'blocked' ? 'blocked' : 'unblocked') : 'updated', 'users', $id, $old, $u->only(array_keys($data)));

        return $this->present($u->refresh());
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'users', 'delete');
        abort_if($id === $request->user()->id, 422, 'You cannot delete your own account.');
        $u = User::findOrFail($id);
        abort_if($u->role === Perm::A && User::where('role', Perm::A)->count() <= 1, 422, 'Keep at least one Administrator.');
        $u->tokens()->delete();
        $u->delete();
        Audit::log($request->user(), 'deleted', 'users', $id, $u->only(['name', 'email', 'role']));

        return response()->json(null, 204);
    }

    public function restore(Request $request, int $id): array
    {
        Perm::check($request->user(), 'users', 'delete');
        $u = User::onlyTrashed()->findOrFail($id);
        abort_if(User::where('email', $u->email)->exists(), 422, 'Another account now uses this email.');
        $u->restore();
        Audit::log($request->user(), 'restored', 'users', $id);

        return $this->present($u);
    }
}
