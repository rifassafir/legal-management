<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Issues a Sanctum personal access token for React Native / third-party
     * clients. The React web app instead uses Sanctum's stateful SPA cookie
     * flow (see config/sanctum.php) and never touches this endpoint.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
            'device_name' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Auth::getProvider()->validateCredentials($user, $data)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => $this->me($request, $user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /**
     * Returns the logged-in user plus their EFFECTIVE permission set and
     * nav-relevant role info. The React/React Native sidebar is built
     * entirely from this payload — nothing about roles is hardcoded client-side.
     */
    public function me(Request $request, ?User $user = null)
    {
        $user ??= $request->user();
        $user->load('roles', 'branch');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('name'),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'branch' => $user->branch?->only(['id', 'name', 'code']),
            'is_scoped' => $user->isScoped(),
        ];
    }
}
