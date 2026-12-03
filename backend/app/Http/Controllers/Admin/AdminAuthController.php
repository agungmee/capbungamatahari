<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Concerns\RespondsJson;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    use RespondsJson;

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = \App\Models\User::where('email', $data['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return $this->fail('Kredensial tidak sesuai.', 401);
        }

        if (! $user->isAdmin()) {
            return $this->fail('Akun ini bukan akun admin.', 403);
        }

        $token = $user->createToken('admin')->plainTextToken;

        return $this->ok([
            'token' => $token,
            'user' => AuthController::userResource($user),
        ]);
    }
}
