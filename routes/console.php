<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Membuat admin pertama di hosting dari env ADMIN_EMAIL & ADMIN_PASSWORD (tanpa akun demo).
Artisan::command('jagain:admin', function () {
    $email = env('ADMIN_EMAIL');
    $password = (string) env('ADMIN_PASSWORD');

    if (! $email || strlen($password) < 12) {
        $this->warn('Admin tidak dibuat: isi ADMIN_EMAIL dan ADMIN_PASSWORD (minimal 12 karakter).');

        return;
    }

    \App\Models\User::firstOrCreate(
        ['email' => $email],
        ['name' => 'Admin', 'password' => bcrypt($password), 'role' => 'admin', 'status' => 'active'],
    );
})->purpose('Buat akun admin pertama dari variabel lingkungan');
