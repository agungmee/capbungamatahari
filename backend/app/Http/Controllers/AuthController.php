<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use RespondsJson;

    public function __construct(private readonly OtpService $otp) {}

    /**
     * POST /auth/otp/request — rate limit 3/10menit per nomor (middleware throttle:otp).
     */
    public function requestOtp(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'regex:/^(08|\+628)[0-9]{7,12}$/'],
        ]);

        $code = $this->otp->issue($data['phone']);

        $payload = ['message' => 'Kode OTP telah dikirim ke WhatsApp '. $data['phone'] .'.'];

        // dev_otp hanya saat APP_ENV=local
        if (app()->environment('local')) {
            $payload['dev_otp'] = $code;
        }

        return $this->ok($payload);
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'regex:/^(08|\+628)[0-9]{7,12}$/'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $this->otp->verify($data['phone'], $data['code'])) {
            return $this->fieldErrors(['code' => ['Kode OTP salah atau sudah kedaluwarsa.']]);
        }

        $phone = self::normalizePhone($data['phone']);

        $user = User::firstWhere('phone', $phone);

        if (! $user) {
            // OTP login otomatis mendaftarkan akun baru (tanpa kata sandi)
            $user = User::create([
                'name' => 'Pelanggan '.substr($phone, -4),
                'phone' => $phone,
                'role' => User::ROLE_CUSTOMER,
                'phone_verified_at' => now(),
            ]);
        } elseif (! $user->phone_verified_at) {
            $user->update(['phone_verified_at' => now()]);
        }

        $token = $user->createToken('spa')->plainTextToken;

        return $this->ok([
            'token' => $token,
            'user' => self::userResource($user),
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z0-9_.]+$/', 'unique:users,username'],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^(08|\+628)[0-9]{7,12}$/', 'unique:users,phone'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', Password::min(6)],
        ]);

        $user = User::create([
            'username' => $data['username'],
            'name' => $data['name'],
            'phone' => self::normalizePhone($data['phone']),
            'email' => $data['email'] ?? null,
            'password' => $data['password'] ?? null,
            'role' => User::ROLE_CUSTOMER,
            'phone_verified_at' => now(),
        ]);

        $token = $user->createToken('spa')->plainTextToken;

        return $this->ok([
            'token' => $token,
            'user' => self::userResource($user),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [], [
            'identifier' => 'email/telepon',
        ]);

        $identifier = trim($data['identifier']);

        // Identifier: email (ada @), nomor telepon, atau username.
        $user = str_contains($identifier, '@')
            ? User::where('email', $identifier)->first()
            : (preg_match('/^(08|\+628)[0-9]/', $identifier)
                ? User::where('phone', self::normalizePhone($identifier))->first()
                : User::where('username', $identifier)->first());

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return $this->fail('Kredensial tidak sesuai.', 401);
        }

        $token = $user->createToken('spa')->plainTextToken;

        return $this->ok([
            'token' => $token,
            'user' => self::userResource($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->ok(['message' => 'Berhasil keluar.']);
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        if (str_starts_with($phone, '+62')) {
            return '0'.substr($phone, 3);
        }
        if (str_starts_with($phone, '62')) {
            return '0'.substr($phone, 2);
        }

        return $phone;
    }

    public static function userResource(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
        ];
    }
}
