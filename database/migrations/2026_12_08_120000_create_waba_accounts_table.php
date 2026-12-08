<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waba_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('connection_mode', 40)->index();
            $table->string('waba_id', 64)->index();
            $table->string('phone_number_id', 64)->unique();
            $table->string('display_phone', 32)->nullable();
            $table->text('access_token');
            $table->text('webhook_verify_token');
            $table->string('quality_rating', 16)->nullable();
            $table->string('messaging_tier', 64)->nullable();
            $table->string('history_sync_status', 24)->nullable();
            $table->unsignedTinyInteger('history_sync_progress')->default(0);
            $table->timestamp('last_app_echo_at')->nullable()->index();
            $table->timestamp('coexistence_alert_day10_sent_at')->nullable();
            $table->timestamp('coexistence_alert_day13_sent_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index(['connection_mode', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waba_accounts');
    }
};
