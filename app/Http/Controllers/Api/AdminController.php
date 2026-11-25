<?php
// ─────────────────────────────────────────────────────────────────
// app/Http/Controllers/Api/AdminController.php
// ─────────────────────────────────────────────────────────────────
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Profile;
use App\Models\ProfileModulePermission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserModulePermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    // ── Schema guards ─────────────────────────────────────────────
    private function hasRolesTable(): bool
    {
        return Schema::hasTable('roles');
    }

    private function hasProfilesTable(): bool
    {
        return Schema::hasTable('profiles');
    }

    // ═════════════════════════════════════════════════════════════
    // USERS
    // ═════════════════════════════════════════════════════════════

    // GET /api/admin/users
    public function userIndex(Request $request)
    {
        $query = User::query()
            ->when($request->search, fn($q) => $q->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%")
                    ->orWhere('username', 'like', "%{$request->search}%");
            }))
            ->when($request->role, fn($q) => $q->where('role', $request->role))
            ->when(
                $request->is_active !== null && $request->is_active !== '',
                fn($q) => $q->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN))
            )
            ->orderBy('name');

        if ($this->hasRolesTable()) {
            $query->with('roles');
        }
        if ($this->hasProfilesTable()) {
            $query->with('profiles');
        }

        $paginated = $query->paginate($request->per_page ?? 20);

        $paginated->getCollection()->transform(fn($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'username' => $u->username,
            'role' => $u->role,
            'department' => $u->department,
            'phone' => $u->phone,
            'is_active' => (bool) $u->is_active,
            'last_login_at' => $u->last_login_at,
            'roles' => $u->roles ?? collect(),
            'profiles' => $u->profiles ?? collect(),
        ]);

        return response()->json(['status' => 'ok', 'data' => $paginated]);
    }

    // GET /api/admin/users/{id}
    public function userShow(string $id)
    {
        $query = User::query()->with('modulePermissions.module');
        if ($this->hasRolesTable()) {
            $query->with('roles');
        }
        if ($this->hasProfilesTable()) {
            $query->with('profiles');
        }

        $user = $query->findOrFail($id);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'role' => $user->role,
                'department' => $user->department,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'last_login_at' => $user->last_login_at,
                'roles' => $user->roles ?? collect(),
                'profiles' => $user->profiles ?? collect(),
                'modulePermissions' => $user->modulePermissions ?? collect(),
            ],
        ]);
    }

    // POST /api/admin/users
    public function userStore(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'username' => 'required|string|max:50|unique:users,username|alpha_dash',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:admin,management,normal',
            'department' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'is_active' => 'boolean',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'username' => $request->username,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'department' => $request->department,
            'phone' => $request->phone,
            'is_active' => $request->input('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        if ($this->hasRolesTable() && $request->filled('role_ids')) {
            $user->roles()->sync($request->role_ids);
        }

        // Apply profile permissions immediately on user creation
        if ($this->hasProfilesTable() && $request->filled('profile_ids')) {
            $user->profiles()->sync($request->profile_ids);
            $this->applyProfilePermissionsToUser($user, $request->profile_ids);
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'User created successfully.',
            'data' => ['id' => $user->id, 'name' => $user->name],
        ], 201);
    }

    // PUT /api/admin/users/{id}
    public function userUpdate(Request $request, string $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email', Rule::unique('users')->ignore($user->id)],
            'username' => ['sometimes', 'required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($user->id)],
            'password' => 'sometimes|nullable|string|min:8|confirmed',
            'role' => 'sometimes|required|in:admin,management,normal',
            'department' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'is_active' => 'boolean',
        ]);

        $data = $request->only(['name', 'email', 'username', 'role', 'department', 'phone', 'is_active']);
        $data['updated_by'] = auth()->id();

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        if ($this->hasRolesTable() && $request->has('role_ids')) {
            $user->roles()->sync($request->role_ids ?? []);
        }

        // Re-apply profile permissions whenever profiles are updated
        if ($this->hasProfilesTable() && $request->has('profile_ids')) {
            $profileIds = $request->profile_ids ?? [];
            $user->profiles()->sync($profileIds);
            if (!empty($profileIds)) {
                $this->applyProfilePermissionsToUser($user, $profileIds);
            }
        }

        if (isset($data['is_active']) && !$data['is_active']) {
            $user->tokens()->delete();
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'User updated successfully.',
            'data' => ['id' => $user->id, 'name' => $user->name],
        ]);
    }

    // DELETE /api/admin/users/{id}
    public function userDestroy(string $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return response()->json(['status' => 'error', 'message' => 'Cannot delete your own account.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();
        $user->update(['is_active' => 0]);
        return response()->json(['status' => 'ok', 'message' => 'User deleted.']);
    }
    public function getLots()
    {
        $lots = Receiving::where('is_active', 1)
            ->select('id', 'lot_no')
            ->get();

        if ($lots->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No lots found.'
            ], 404);
        }

        return response()->json([
            'status' => 'ok',
            'data' => $lots
        ]);
    }

    // PATCH /api/admin/users/{id}/toggle-status
    public function userToggleStatus(string $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return response()->json(['status' => 'error', 'message' => 'Cannot disable your own account.'], 422);
        }

        $user->update(['is_active' => !$user->is_active, 'updated_by' => auth()->id()]);

        if (!$user->is_active) {
            $user->tokens()->delete();
        }

        return response()->json([
            'status' => 'ok',
            'message' => $user->is_active ? 'User enabled.' : 'User disabled.',
            'data' => ['is_active' => $user->is_active],
        ]);
    }

    // GET /api/admin/users/{id}/permissions
    public function userPermissions(string $id)
    {
        $user = User::with(['modulePermissions.module'])->findOrFail($id);

        // ONLY admin has full access — return shortcut flag so JS shows full-access banner
        if ($user->isAdmin()) {
            return response()->json([
                'status' => 'ok',
                'data' => [
                    'full_access' => true,
                    'role' => $user->role,
                    'permissions' => [],
                ],
            ]);
        }

        // management + normal users: return their actual permission rows
        return response()->json([
            'status' => 'ok',
            'data' => $user->modulePermissions->map(fn($p) => [
                'module_id' => $p->module_id,
                'can_view' => (bool) $p->can_view,
                'can_create' => (bool) $p->can_create,
                'can_edit' => (bool) $p->can_edit,
                'can_delete' => (bool) $p->can_delete,
                'can_cancel' => (bool) $p->can_cancel,
                'module' => $p->module ? [
                    'id' => $p->module->id,
                    'name' => $p->module->name,
                    'slug' => $p->module->slug,
                    'group' => $p->module->group,
                ] : null,
            ]),
        ]);
    }

    // PUT /api/admin/users/{id}/permissions
    public function userUpdatePermissions(Request $request, string $id)
    {
        $user = User::findOrFail($id);

        // Admin has full access — no point setting permissions for them
        if ($user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Admin users have full access. Permissions are not applicable.',
            ], 422);
        }

        // management + normal users: allow permission updates

        $request->validate([
            'permissions' => 'required|array',
            'permissions.*.module_id' => 'required|integer|exists:modules,id',
            'permissions.*.can_view' => 'boolean',
            'permissions.*.can_create' => 'boolean',
            'permissions.*.can_edit' => 'boolean',
            'permissions.*.can_delete' => 'boolean',
            'permissions.*.can_cancel' => 'boolean',
        ]);

        UserModulePermission::where('user_id', $user->id)->delete();

        $permissions = collect($request->permissions)->map(fn($p) => [
            'user_id' => $user->id,
            'module_id' => $p['module_id'],
            'can_view' => $p['can_view'] ?? true,
            'can_create' => $p['can_create'] ?? false,
            'can_edit' => $p['can_edit'] ?? false,
            'can_delete' => $p['can_delete'] ?? false,
            'can_cancel' => $p['can_cancel'] ?? false,
            'granted_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ])->toArray();

        UserModulePermission::insert($permissions);

        return response()->json([
            'status' => 'ok',
            'message' => 'Permissions updated.',
            'data' => UserModulePermission::with('module')->where('user_id', $user->id)->get(),
        ]);
    }

    // POST /api/admin/users/{id}/apply-profile
    public function applyProfileToUser(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $profileIds = $request->validate([
            'profile_ids' => 'required|array',
            'profile_ids.*' => 'integer|exists:profiles,id',
        ])['profile_ids'];

        $this->applyProfilePermissionsToUser($user, $profileIds);

        return response()->json([
            'status' => 'ok',
            'message' => 'Profile permissions applied.',
            'data' => UserModulePermission::with('module')->where('user_id', $user->id)->get(),
        ]);
    }

    // ── HELPER: merge profile permissions → user permissions ──────
    // Uses updateOrCreate so booleans are cast correctly.
    // When a user has multiple profiles, permissions are MERGED with OR logic
    // (if ANY profile grants can_create, the user gets can_create).
    private function applyProfilePermissionsToUser(User $user, array $profileIds): void
    {
        if (!$this->hasProfilesTable() || empty($profileIds)) {
            return;
        }

        $profilePerms = ProfileModulePermission::whereIn('profile_id', $profileIds)->get();

        // Group by module_id and merge with OR — most-permissive wins
        $merged = [];
        foreach ($profilePerms as $pp) {
            $mid = $pp->module_id;
            if (!isset($merged[$mid])) {
                $merged[$mid] = [
                    'can_view' => false,
                    'can_create' => false,
                    'can_edit' => false,
                    'can_delete' => false,
                    'can_cancel' => false,
                ];
            }
            $merged[$mid]['can_view'] = $merged[$mid]['can_view'] || (bool) $pp->can_view;
            $merged[$mid]['can_create'] = $merged[$mid]['can_create'] || (bool) $pp->can_create;
            $merged[$mid]['can_edit'] = $merged[$mid]['can_edit'] || (bool) $pp->can_edit;
            $merged[$mid]['can_delete'] = $merged[$mid]['can_delete'] || (bool) $pp->can_delete;
            $merged[$mid]['can_cancel'] = $merged[$mid]['can_cancel'] || (bool) $pp->can_cancel;
        }

        foreach ($merged as $moduleId => $perms) {
            UserModulePermission::updateOrCreate(
                ['user_id' => $user->id, 'module_id' => $moduleId],
                array_merge($perms, ['granted_by' => auth()->id()])
            );
        }
    }

    // ═════════════════════════════════════════════════════════════
    // ROLES
    // ═════════════════════════════════════════════════════════════

    public function roleIndex(Request $request)
    {
        if (!$this->hasRolesTable()) {
            return response()->json(['status' => 'ok', 'data' => ['data' => [], 'total' => 0]]);
        }

        $roles = Role::withCount('users')
            ->when($request->search, fn($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderBy('name')
            ->paginate($request->per_page ?? 50);

        return response()->json(['status' => 'ok', 'data' => $roles]);
    }

    public function roleStore(Request $request)
    {
        if (!$this->hasRolesTable()) {
            return response()->json(['status' => 'error', 'message' => 'Roles table not found.'], 404);
        }

        $request->validate([
            'name' => 'required|string|max:100|unique:roles,name',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $role = Role::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name, '_'),
            'description' => $request->description,
            'is_active' => $request->input('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        return response()->json(['status' => 'ok', 'message' => 'Role created.', 'data' => $role], 201);
    }

    public function roleUpdate(Request $request, string $id)
    {
        $role = Role::findOrFail($id);

        $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('roles')->ignore($role->id)],
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $role->update(array_merge(
            $request->only(['name', 'description', 'is_active']),
            ['slug' => Str::slug($request->name ?? $role->name, '_'), 'updated_by' => auth()->id()]
        ));

        return response()->json(['status' => 'ok', 'message' => 'Role updated.', 'data' => $role->fresh()]);
    }

    public function roleDestroy(string $id)
    {
        $role = Role::findOrFail($id);

        if ($role->users()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Cannot delete a role with assigned users.'], 422);
        }

        $role->delete();
        return response()->json(['status' => 'ok', 'message' => 'Role deleted.']);
    }

    // ═════════════════════════════════════════════════════════════
    // PROFILES
    // ═════════════════════════════════════════════════════════════

    public function profileIndex(Request $request)
    {
        if (!$this->hasProfilesTable()) {
            return response()->json(['status' => 'ok', 'data' => ['data' => [], 'total' => 0]]);
        }

        $profiles = Profile::withCount('users')
            ->with(['modulePermissions.module'])
            ->when($request->search, fn($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderBy('name')
            ->paginate($request->per_page ?? 50);

        return response()->json(['status' => 'ok', 'data' => $profiles]);
    }

    public function profileShow(string $id)
    {
        $profile = Profile::with(['modulePermissions.module'])->findOrFail($id);
        return response()->json(['status' => 'ok', 'data' => $profile]);
    }

    public function profileStore(Request $request)
    {
        if (!$this->hasProfilesTable()) {
            return response()->json(['status' => 'error', 'message' => 'Profiles table not found.'], 404);
        }

        $request->validate([
            'name' => 'required|string|max:100|unique:profiles,name',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $profile = Profile::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name, '_'),
            'description' => $request->description,
            'is_active' => $request->input('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        return response()->json(['status' => 'ok', 'message' => 'Profile created.', 'data' => $profile], 201);
    }

    public function profileUpdate(Request $request, string $id)
    {
        $profile = Profile::findOrFail($id);

        $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('profiles')->ignore($profile->id)],
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $profile->update(array_merge(
            $request->only(['name', 'description', 'is_active']),
            ['slug' => Str::slug($request->name ?? $profile->name, '_'), 'updated_by' => auth()->id()]
        ));

        return response()->json(['status' => 'ok', 'message' => 'Profile updated.', 'data' => $profile->fresh()]);
    }

    public function profileDestroy(string $id)
    {
        $profile = Profile::findOrFail($id);

        if ($profile->users()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Cannot delete a profile with assigned users.'], 422);
        }

        $profile->modulePermissions()->delete();
        $profile->delete();

        return response()->json(['status' => 'ok', 'message' => 'Profile deleted.']);
    }

    // PUT /api/admin/profiles/{id}/permissions
    // After saving, push updated permissions to every assigned user
    public function profileUpdatePermissions(Request $request, string $id)
    {
        $profile = Profile::with('users.profiles')->findOrFail($id);

        $request->validate([
            'permissions' => 'required|array',
            'permissions.*.module_id' => 'required|integer|exists:modules,id',
            'permissions.*.can_view' => 'boolean',
            'permissions.*.can_create' => 'boolean',
            'permissions.*.can_edit' => 'boolean',
            'permissions.*.can_delete' => 'boolean',
            'permissions.*.can_cancel' => 'boolean',
        ]);

        ProfileModulePermission::where('profile_id', $profile->id)->delete();

        $perms = collect($request->permissions)->map(fn($p) => [
            'profile_id' => $profile->id,
            'module_id' => $p['module_id'],
            'can_view' => $p['can_view'] ?? true,
            'can_create' => $p['can_create'] ?? false,
            'can_edit' => $p['can_edit'] ?? false,
            'can_delete' => $p['can_delete'] ?? false,
            'can_cancel' => $p['can_cancel'] ?? false,
            'granted_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ])->toArray();

        ProfileModulePermission::insert($perms);

        // Push updated permissions to every user who has this profile assigned
        foreach ($profile->users as $user) {
            $userProfileIds = $user->profiles->pluck('id')->toArray();
            $this->applyProfilePermissionsToUser($user, $userProfileIds);
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Profile permissions updated and pushed to assigned users.',
            'data' => ProfileModulePermission::with('module')->where('profile_id', $profile->id)->get(),
        ]);
    }

    // ═════════════════════════════════════════════════════════════
    // MODULES
    // ═════════════════════════════════════════════════════════════

    public function moduleIndex(Request $request)
    {
        if (!Schema::hasTable('modules')) {
            return response()->json(['status' => 'ok', 'data' => []]);
        }

        $modules = Module::orderBy('sort_order')
            ->when($request->search, fn($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->group, fn($q) => $q->where('group', $request->group))
            ->get();

        return response()->json(['status' => 'ok', 'data' => $modules]);
    }

    public function moduleStore(Request $request)
    {
        if (!Schema::hasTable('modules')) {
            return response()->json(['status' => 'error', 'message' => 'Modules table not found.'], 404);
        }

        $request->validate([
            'name' => 'required|string|max:100|unique:modules,name',
            'group' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer',
            'is_active' => 'boolean',
        ]);

        $module = Module::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name, '_'),
            'group' => $request->group,
            'description' => $request->description,
            'sort_order' => $request->sort_order ?? 0,
            'is_active' => $request->input('is_active', true),
        ]);

        return response()->json(['status' => 'ok', 'message' => 'Module created.', 'data' => $module], 201);
    }

    public function moduleUpdate(Request $request, string $id)
    {
        $module = Module::findOrFail($id);

        $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('modules')->ignore($module->id)],
            'group' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer',
            'is_active' => 'boolean',
        ]);

        $module->update(array_merge(
            $request->only(['name', 'group', 'description', 'sort_order', 'is_active']),
            ['slug' => Str::slug($request->name ?? $module->name, '_')]
        ));

        return response()->json(['status' => 'ok', 'message' => 'Module updated.', 'data' => $module->fresh()]);
    }

    public function moduleDestroy(string $id)
    {
        $module = Module::findOrFail($id);
        $module->profilePermissions()->delete();
        $module->userPermissions()->delete();
        $module->delete();

        return response()->json(['status' => 'ok', 'message' => 'Module deleted.']);
    }
}