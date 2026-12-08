<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('assigned_agent_id')->nullable()->after('contact_id')
                ->constrained('users')->nullOnDelete();
            $table->boolean('bot_paused')->default(false)->after('status')->index();
            $table->string('bot_paused_by', 32)->nullable()->after('bot_paused');
            $table->timestamp('window_expires_at')->nullable()->after('last_message_at')->index();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['tenant_id', 'created_at'], 'messages_tenant_created_partition_idx');
        });

        Schema::create('canned_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('shortcut', 64);
            $table->string('title');
            $table->text('body');
            $table->timestamps();

            $table->unique(['tenant_id', 'shortcut']);
        });

        Schema::create('chatbot_flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger_type', 32)->default('keyword')->index();
            $table->string('trigger_value')->nullable();
            $table->json('nodes_json');
            $table->json('edges_json');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['waba_account_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_flows');
        Schema::dropIfExists('canned_responses');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_tenant_created_partition_idx');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_agent_id');
            $table->dropColumn(['bot_paused', 'bot_paused_by', 'window_expires_at']);
        });
    }
};
