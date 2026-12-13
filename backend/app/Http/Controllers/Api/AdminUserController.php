<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminUserRequest;
use App\Http\Requests\UpdateAdminUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminUserController extends Controller
{
    public function index()
    {
        return UserResource::collection(User::with(['roles.permissions', 'permissions'])->orderBy('name')->paginate(20));
    }

    public function options(): JsonResponse
    {
        $roles = Role::query()->where('guard_name', 'web')->whereIn('name', ['Finance', 'Support'])
            ->with('permissions')->orderBy('name')->get();

        return response()->json(['data' => [
            'roles' => $roles->pluck('name')->values(),
            'role_permissions' => $roles->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->values()]),
            'permissions' => Permission::query()->where('guard_name', 'web')->whereNotIn('name', ['admins.manage', 'audit.view'])->orderBy('name')->pluck('name')->values(),
        ]]);
    }

    public function store(StoreAdminUserRequest $request): UserResource
    {
        $data = $request->validated();
        $role = $data['role'];
        $permissions = $data['permissions'] ?? [];
        unset($data['role'],$data['permissions']);
        $data['password'] = Hash::make($data['password']);
        $data['is_active'] = $data['is_active'] ?? true;
        $user = DB::transaction(function () use ($data, $role, $permissions): User {
            $user = User::create($data);
            $user->assignRole($role);
            $user->syncPermissions($permissions);

            return $user;
        });

        return new UserResource($user->load('roles.permissions', 'permissions'));
    }

    public function show(User $adminUser): UserResource
    {
        return new UserResource($adminUser->load('roles.permissions', 'permissions'));
    }

    public function update(UpdateAdminUserRequest $request, User $adminUser): UserResource
    {
        $data = $request->validated();
        $role = $data['role'] ?? null;
        $permissions = $data['permissions'] ?? null;
        unset($data['role'],$data['permissions']);
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }
        if ($adminUser->is(auth()->user()) && ($data['is_active'] ?? true) === false) {
            abort(422, 'You cannot deactivate your own account.');
        }
        $adminUser->update($data);
        if ($role !== null) {
            $adminUser->syncRoles([$role]);
        }
        if ($permissions !== null) {
            $adminUser->syncPermissions($permissions);
        }
        if (! $adminUser->is_active) {
            $adminUser->tokens()->delete();
        }

        return new UserResource($adminUser->load('roles.permissions', 'permissions'));
    }

    public function destroy(User $adminUser): JsonResponse
    {
        abort_if($adminUser->is(auth()->user()), 422, 'You cannot delete your own account.');
        $adminUser->tokens()->delete();
        $adminUser->delete();

        return response()->json(status: 204);
    }
}
