<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit log aksi admin. Sebelumnya proyek hanya punya log request (scan_histories), lihat threat-model T5.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('subject', 255)->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('site_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain', 255)->index();
            $table->string('target_url', 600);
            $table->json('scopes');
            $table->string('status', 16)->default('queued')->index(); // queued | running | done | failed
            $table->string('stage', 120)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('consented_at');
            $table->string('ip_address', 45)->nullable();
            $table->json('findings')->nullable();
            $table->json('summary')->nullable();
            $table->json('tool_versions')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_scans');
        Schema::dropIfExists('audit_logs');
    }
};
