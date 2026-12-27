<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('subscription_id');
            $table->string('order_id', 64)->unique();
            $table->string('provider', 32);
            $table->string('provider_reference', 100)->nullable();
            $table->string('payment_type', 40)->nullable();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('IDR');
            $table->string('status', 24)->default('pending');
            $table->string('snap_token', 100)->nullable();
            $table->text('checkout_url')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('provider_payload')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['tenant_id', 'subscription_id'])
                ->references(['tenant_id', 'id'])
                ->on('subscriptions')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
