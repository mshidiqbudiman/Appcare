<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('password_reset_otps', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('code_hash')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('resend_available_at')->nullable();
            $table->timestamp('resend_window_started_at')->nullable();
            $table->unsignedTinyInteger('resend_count')->default(0);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->string('authorization_hash')->nullable();
            $table->timestamp('authorization_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_otps');
    }
};
