<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->nullable()->constrained('waba_accounts')->nullOnDelete();
            $table->string('wa_id', 32);
            $table->string('phone', 32)->nullable();
            $table->string('name')->nullable();
            $table->string('profile_name')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'wa_id']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('status', 32)->default('open')->index();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('free_entry_point_until')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'waba_account_id', 'contact_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('wamid', 128)->nullable()->unique();
            $table->string('direction', 16)->default('inbound');
            $table->string('origin', 32)->default('cloud_api');
            $table->string('type', 32)->default('text');
            $table->text('body')->nullable();
            $table->string('media_id', 128)->nullable();
            $table->string('media_path')->nullable();
            $table->string('media_mime_type', 128)->nullable();
            $table->unsignedBigInteger('media_size')->nullable();
            $table->string('status', 32)->default('received')->index();
            $table->boolean('is_billable')->default(true);
            $table->json('referral_json')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
            $table->index(['tenant_id', 'waba_account_id']);
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('meta_template_id', 64)->nullable()->index();
            $table->string('name');
            $table->string('language', 24)->default('en_US');
            $table->string('category', 32)->nullable();
            $table->string('status', 32)->default('PENDING')->index();
            $table->text('rejected_reason')->nullable();
            $table->timestamps();

            $table->unique(['waba_account_id', 'name', 'language']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('name');
            $table->string('status', 32)->default('draft')->index();
            $table->string('paused_reason')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamps();

            $table->index(['waba_account_id', 'status']);
        });

        Schema::create('failed_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('waba_account_id')->nullable()->constrained('waba_accounts')->nullOnDelete();
            $table->string('queue', 64)->index();
            $table->string('job_class');
            $table->json('payload_json');
            $table->text('exception_message');
            $table->longText('exception_trace')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->string('status', 24)->default('failed')->index();
            $table->timestamp('replayed_at')->nullable();
            $table->timestamp('failed_at')->useCurrent()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_webhooks');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contacts');
    }
};
