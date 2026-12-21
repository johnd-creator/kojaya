<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cooperative_advance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cooperative_member_id')->constrained()->restrictOnDelete();
            $table->foreignId('cooperative_contribution_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->string('request_hash', 64);
            $table->string('start_period', 7);
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 18, 2);
            $table->date('paid_at');
            $table->string('payment_method', 16);
            $table->string('reference_no')->nullable();
            $table->text('notes')->nullable();
            $table->string('proof_path')->nullable();
            $table->string('status', 16)->default('APPROVED');
            $table->json('allocations');
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['organization_id', 'idempotency_key'], 'advance_org_idempotency_unique');
            $table->timestamps();
        });
        Schema::table('cooperative_payments', function (Blueprint $table) {
            $table->foreignId('cooperative_advance_payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['cooperative_advance_payment_id', 'cooperative_dues_invoice_id'], 'advance_invoice_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cooperative_payments', function (Blueprint $table) {
            $table->dropUnique('advance_invoice_unique');
            $table->dropConstrainedForeignId('cooperative_advance_payment_id');
        });
        Schema::dropIfExists('cooperative_advance_payments');
    }
};
