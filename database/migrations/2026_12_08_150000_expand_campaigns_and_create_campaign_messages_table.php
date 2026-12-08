<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('template_id')->nullable()->after('waba_account_id')
                ->constrained('whatsapp_templates')->nullOnDelete();
            $table->foreignId('segment_id')->nullable()->after('template_id')
                ->constrained('contact_segments')->nullOnDelete();
            $table->foreignId('media_cache_id')->nullable()->after('segment_id')
                ->constrained('media_cache')->nullOnDelete();
            $table->json('variable_mapping_json')->nullable()->after('media_cache_id');
            $table->timestamp('scheduled_at')->nullable()->after('paused_at')->index();
            $table->timestamp('started_at')->nullable()->after('scheduled_at');
            $table->timestamp('completed_at')->nullable()->after('started_at');
            $table->unsignedInteger('total_count')->default(0)->after('completed_at');
            $table->unsignedInteger('sent_count')->default(0)->after('total_count');
            $table->unsignedInteger('delivered_count')->default(0)->after('sent_count');
            $table->unsignedInteger('read_count')->default(0)->after('delivered_count');
            $table->unsignedInteger('failed_count')->default(0)->after('read_count');
        });

        Schema::create('campaign_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('wamid', 128)->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_messages');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
            $table->dropConstrainedForeignId('segment_id');
            $table->dropConstrainedForeignId('media_cache_id');
            $table->dropColumn([
                'variable_mapping_json',
                'scheduled_at',
                'started_at',
                'completed_at',
                'total_count',
                'sent_count',
                'delivered_count',
                'read_count',
                'failed_count',
            ]);
        });
    }
};
