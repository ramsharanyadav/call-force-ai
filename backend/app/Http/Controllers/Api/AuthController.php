<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', strtolower($request->string('email')->toString()))->first();
        if (! $user || ! $user->is_active || ! Hash::check($request->string('password')->toString(), $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }
        $token = $user->createToken($request->validated('device_name'));

        return response()->json(['token' => $token->plainTextToken, 'user' => new UserResource($user->load('roles.permissions', 'permissions'))]);
    }

    public function me(): UserResource
    {
        return new UserResource(auth()->user()->load('roles.permissions', 'permissions'));
    }

    public function logout(): JsonResponse
    {
        auth()->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out.']);
    }
}
