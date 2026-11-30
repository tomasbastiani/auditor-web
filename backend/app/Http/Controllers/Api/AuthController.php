<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AgencyProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, AgencyProvisioner $provisioner)
    {
        [, $user] = $provisioner->create(
            $request->input('agency_name'),
            $request->input('name'),
            $request->input('email'),
            $request->input('password'),
        );

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user' => new UserResource($user->load('agency')),
        ], 201);
    }

    public function login(LoginRequest $request)
    {
        $user = User::withoutGlobalScopes()->where('email', strtolower($request->input('email')))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            return response()->json(['message' => 'El email o la contraseña no son correctos.', 'errors' => [
                'email' => ['El email o la contraseña no son correctos.'],
            ]], 422);
        }
        if (! $user->is_active) {
            return response()->json(['message' => 'Tu usuario está desactivado. Consultá con el responsable de tu agencia.'], 403);
        }

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user' => new UserResource($user->load('agency')),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request)
    {
        return new UserResource($request->user()->load('agency'));
    }
}
