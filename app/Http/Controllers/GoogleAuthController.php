<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect()
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Login Google dibatalkan atau gagal. Silakan coba lagi.');
        }

        $email = Str::lower((string) $google->getEmail());
        if ($email === '' || !filter_var($google->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->fail('Email akun Google ini belum terverifikasi.');
        }

        $isNew = false;
        $user = User::where('google_id', $google->getId())->first();

        if (!$user && ($user = User::where('email', $email)->first())) {
            // Admin hanya boleh masuk dengan kata sandi.
            if ($user->isAdmin()) {
                return $this->fail('Akun admin hanya bisa masuk dengan kata sandi.');
            }
            // Pendaftaran email tidak diverifikasi: orang lain bisa saja sudah mendaftarkan alamat ini.
            // Pemilik email (dibuktikan Google) mengambil alih; kata sandi dan sesi lama dibatalkan.
            $user->forceFill(['google_id' => $google->getId(), 'password' => Str::random(40), 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if (!$user) {
            $user = new User(['name' => Str::limit($google->getName() ?: $email, 100, ''), 'email' => $email, 'password' => Str::random(40), 'role' => 'user', 'status' => 'active']);
            $user->forceFill(['google_id' => $google->getId()])->save();
            $isNew = true;
        }

        if ($user->status !== 'active') {
            return $this->fail('Akun ini dinonaktifkan oleh administrator.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return redirect()->route($isNew ? 'plans' : 'dashboard');
    }

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    private function fail(string $message)
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
