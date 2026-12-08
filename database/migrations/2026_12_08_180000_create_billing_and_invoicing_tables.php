<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_rates', function (Blueprint $table) {
            $table->id();
            $table->string('country_code', 8)->index();
            $table->string('category', 32)->index();
            $table->string('currency', 8)->default('USD');
            $table->unsignedInteger('meta_cost_cents')->default(0);
            $table->unsignedInteger('saas_markup_cents')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_code', 'category', 'currency']);
        });

        Schema::create('monthly_service_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->constrained('waba_accounts')->cascadeOnDelete();
            $table->string('year_month', 7);
            $table->unsignedInteger('free_used')->default(0);
            $table->timestamps();

            $table->unique(['waba_account_id', 'year_month']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('waba_account_id')->nullable()->constrained('waba_accounts')->nullOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->string('type', 24)->index(); // topup, debit, refund
            $table->string('gateway', 24)->nullable(); // razorpay, stripe, manual
            $table->string('gateway_reference')->nullable()->index();
            $table->integer('amount_cents');
            $table->string('currency', 8)->default('USD');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('invoice_number', 64)->unique();
            $table->string('currency', 8)->default('USD');
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->string('gstin', 32)->nullable();
            $table->string('status', 24)->default('paid');
            $table->json('line_items_json')->nullable();
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();

            $table->index(['tenant_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('monthly_service_quotas');
        Schema::dropIfExists('pricing_rates');
    }
};
