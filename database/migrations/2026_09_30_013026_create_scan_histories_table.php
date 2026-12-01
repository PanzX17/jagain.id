<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_histories', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address', 45)->default('127.0.0.1');
            $table->string('endpoint', 255)->default('/api/v1/scan');
            $table->text('payload');
            $table->string('attack_type', 50)->default('Normal Traffic');
            $table->integer('prediction'); // 0 for normal, 1 for threat/anomaly
            $table->decimal('confidence', 5, 2); // e.g., 99.49
            $table->string('action'); // ALLOWED or BLOCKED
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_histories');
    }
};
