<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per online (Fapshi) payment attempt against a fee. The row is the
 * record that settles any dispute about whether a fellow paid: everything
 * Fapshi said is kept in raw_response.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fapshi_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('environment', 10);
            $table->string('trans_id', 100)->nullable()->unique();
            $table->string('external_id', 100)->unique();
            $table->uuid('fee_id');
            $table->foreignId('fellow_id')->constrained('users')->cascadeOnDelete();
            // What was owed and what was asked for, frozen at the start: the
            // payment is judged against what the fellow was shown.
            $table->decimal('fee_amount', 12, 2);
            $table->decimal('charged_amount', 12, 2);
            // Only filled once Fapshi says SUCCESSFUL (it echoes the asked
            // amount in every state, paid or not).
            $table->decimal('amount_received', 12, 2)->nullable();
            $table->decimal('revenue', 12, 2)->nullable();
            $table->string('currency', 3)->default('XAF');
            // created | pending | successful | failed | expired | mismatched | refundable
            $table->string('status', 20)->default('created');
            $table->string('medium', 30)->nullable();
            $table->string('financial_trans_id', 100)->nullable();
            $table->text('payment_link')->nullable();
            $table->uuid('fee_payment_id')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('raw_request')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->foreign('fee_id')->references('id')->on('fees')->cascadeOnDelete();
            $table->foreign('fee_payment_id')->references('id')->on('fee_payments')->nullOnDelete();
            $table->index(['fee_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fapshi_transactions');
    }
};
