<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris riwayat per (pengguna, domain): memindai domain yang sama lagi memperbarui baris itu,
        // jadi daftar riwayat tidak menumpuk. previous_summary menyimpan ringkasan pemindaian sebelumnya.
        Schema::table('site_scans', function (Blueprint $table) {
            $table->unsignedInteger('scan_count')->default(1)->after('depth');
            $table->json('previous_summary')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('site_scans', function (Blueprint $table) {
            $table->dropColumn(['scan_count', 'previous_summary']);
        });
    }
};
