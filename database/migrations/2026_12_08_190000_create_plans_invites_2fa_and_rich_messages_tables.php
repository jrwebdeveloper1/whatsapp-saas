<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('price_monthly_cents')->default(0);
            $table->unsignedInteger('max_agents')->default(5);
            $table->unsignedInteger('max_waba_numbers')->default(1);
            $table->unsignedInteger('max_contacts')->default(1000);
            $table->unsignedInteger('max_active_flows')->default(3);
            $table->json('included_modules_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('status', 24)->default('active')->index(); // active, trialing, past_due, canceled
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
        });

        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('role', 32)->default('agent');
            $table->json('permissions_json')->nullable();
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('tenant_user', function (Blueprint $table) {
            $table->json('permissions_json')->nullable()->after('role');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('totp_secret')->nullable()->after('password');
            $table->boolean('totp_enabled')->default(false)->after('totp_secret');
        });

        Schema::table('waba_accounts', function (Blueprint $table) {
            $table->boolean('token_expired')->default(false)->after('is_active')->index();
            $table->timestamp('token_expired_at')->nullable()->after('token_expired');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->string('context_wamid', 128)->nullable()->after('wamid')->index();
            $table->string('reaction_emoji', 32)->nullable()->after('body');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE messages ADD FULLTEXT INDEX messages_body_fulltext (body)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE messages DROP INDEX messages_body_fulltext');
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['context_wamid', 'reaction_emoji']);
        });

        Schema::table('waba_accounts', function (Blueprint $table) {
            $table->dropColumn(['token_expired', 'token_expired_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['totp_secret', 'totp_enabled']);
        });

        Schema::table('tenant_user', function (Blueprint $table) {
            $table->dropColumn('permissions_json');
        });

        Schema::dropIfExists('team_invitations');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
