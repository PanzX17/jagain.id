<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_histories', function (Blueprint $table) {
            $table->string('device_id', 40)->nullable()->after('ip_address');
            $table->index(['api_client_id', 'ip_address', 'created_at']);
        });

        Schema::table('api_clients', function (Blueprint $table) {
            $table->unsignedSmallInteger('warn_after')->default(3);   // serangan / 10 menit
            $table->unsignedSmallInteger('block_after')->default(5);  // serangan / 10 menit
            $table->unsignedSmallInteger('login_limit')->default(10); // percobaan login / 5 menit
            $table->unsignedSmallInteger('rate_limit')->default(120); // request / menit
            $table->string('owner_token_hash', 64)->nullable();
        });

        Schema::create('site_visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->string('device_id', 40);
            $table->string('user_agent', 255)->nullable();
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedInteger('attacks')->default(0);
            $table->boolean('trusted')->default(false); // perangkat pemilik website
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['api_client_id', 'ip_address', 'device_id']);
        });

        Schema::create('ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->string('device_id', 40)->nullable(); // null = seluruh IP
            $table->string('kind', 12);                  // warn | throttle | temp | permanent
            $table->string('source', 8);                 // auto | manual
            $table->string('reason', 190);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
            $table->index(['api_client_id', 'lifted_at']);
        });

        Schema::create('health_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $table->boolean('up');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('response_ms')->nullable();
            $table->timestamp('checked_at');
            $table->index(['api_client_id', 'checked_at']);
        });

        // Log dari website membawa pemiliknya, supaya tetap privat walau website-nya dihapus.
        DB::statement('UPDATE scan_histories SET user_id = (SELECT created_by FROM api_clients WHERE api_clients.id = scan_histories.api_client_id) WHERE api_client_id IS NOT NULL AND user_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('health_checks');
        Schema::dropIfExists('ip_blocks');
        Schema::dropIfExists('site_visitors');
        Schema::table('api_clients', fn (Blueprint $table) => $table->dropColumn(['warn_after', 'block_after', 'login_limit', 'rate_limit', 'owner_token_hash']));
        Schema::table('scan_histories', function (Blueprint $table) {
            $table->dropIndex(['api_client_id', 'ip_address', 'created_at']);
            $table->dropColumn('device_id');
        });
    }
};
