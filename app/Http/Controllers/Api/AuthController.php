<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::create($data + ['role' => UserRole::Customer->value]);

        return response()->json([
            'user' => $user,
            'token' => $this->createToken($user, 'customer'),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['As credenciais informadas são inválidas.'],
            ]);
        }

        return response()->json([
            'user' => $user,
            'token' => $this->createToken($user, 'login'),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->load(['addresses', 'cart.items', 'wishlistItems.product']));
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->bearerToken();

        if ($token) {
            $request->user()->tokens()->where('token', hash('sha256', $token))->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    private function createToken(User $user, string $name): string
    {
        $plainToken = Str::random(80);

        $user->tokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plainToken),
            'abilities' => ['*'],
            'expires_at' => now()->addDays(30),
        ]);

        return $plainToken;
    }
}
