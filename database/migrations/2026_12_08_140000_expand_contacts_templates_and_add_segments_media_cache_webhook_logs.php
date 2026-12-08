<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('phone_e164', 32)->nullable()->after('phone')->index();
            $table->json('attributes_json')->nullable()->after('profile_name');
            $table->json('tags_json')->nullable()->after('attributes_json');
            $table->boolean('opted_in')->default(true)->after('tags_json')->index();
            $table->timestamp('opted_out_at')->nullable()->after('opted_in');
            $table->timestamp('last_inbound_at')->nullable()->after('opted_out_at');
            $table->timestamp('anonymized_at')->nullable()->after('last_inbound_at');
        });

        Schema::create('contact_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->json('rules_json');
            $table->unsignedInteger('cached_count')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('waba_account_id')->nullable()->constrained('waba_accounts')->nullOnDelete();
            $table->string('event_type', 64)->nullable()->index();
            $table->json('payload_json');
            $table->string('status', 24)->default('processed')->index();
            $table->timestamp('received_at')->useCurrent()->index();
            $table->timestamps();
        });

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->json('components_json')->nullable()->after('category');
            $table->text('rejection_reason')->nullable()->after('rejected_reason');
        });

        Schema::create('media_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('file_hash', 64);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('file_size');
            $table->string('meta_media_id', 128)->nullable();
            $table->text('header_handle')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['waba_account_id', 'file_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_cache');

        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->dropColumn(['components_json', 'rejection_reason']);
        });

        Schema::dropIfExists('webhook_logs');
        Schema::dropIfExists('contact_segments');

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn([
                'phone_e164',
                'attributes_json',
                'tags_json',
                'opted_in',
                'opted_out_at',
                'last_inbound_at',
                'anonymized_at',
            ]);
        });
    }
};
