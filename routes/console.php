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


// Cek kesehatan website terhubung. Butuh penjadwal: `php artisan schedule:work` (atau cron schedule:run).
Artisan::command('jagain:health', function (\App\Services\SiteHealth $health) {
    \App\Models\ApiClient::where('enabled', true)->whereNotNull('domain')->each(fn ($client) => $health->check($client));
    \App\Models\HealthCheck::where('checked_at', '<', now()->subDay())->delete();
    \App\Models\SiteVisitor::where('last_seen_at', '<', now()->subDays(30))->delete();
})->purpose('Cek apakah website terhubung masih bisa diakses');

\Illuminate\Support\Facades\Schedule::command('jagain:health')->everyMinute()->withoutOverlapping(5);
