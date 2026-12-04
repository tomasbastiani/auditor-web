<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Usuarios de la agencia (solo owner). El owner crea y administra miembros. */
class UserController extends Controller
{
    private const ATTRS = ['name' => 'nombre', 'email' => 'email', 'password' => 'contraseña', 'is_active' => 'activo'];

    public function index()
    {
        $users = User::query()->orderByRaw("role = 'owner' desc")->orderBy('name')->get();

        return response()->json(['data' => UserResource::collection($users)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(8)],
        ], [], self::ATTRS);

        $user = User::create([
            'agency_id' => $request->user()->agency_id,
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => Hash::make($data['password']),
            'role' => User::ROLE_MEMBER,
            'is_active' => true,
        ]);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function update(Request $request, User $user)
    {
        $this->ensureEditable($request, $user);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'nullable', 'string', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
        ], [], self::ATTRS);

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $user->fill($data)->save();

        // Un usuario desactivado o con contraseña nueva pierde sus sesiones abiertas
        if ($user->wasChanged('password') || ($user->wasChanged('is_active') && ! $user->is_active)) {
            $user->tokens()->delete();
        }

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user)
    {
        $this->ensureEditable($request, $user);
        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }

    private function ensureEditable(Request $request, User $user): void
    {
        abort_if((int) $user->agency_id !== (int) $request->user()->agency_id, 404);
        abort_if($user->isOwner(), 403, 'No se puede modificar al responsable de la agencia desde acá.');
    }
}
