<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('letter_number')->nullable()->unique();
            $table->date('letter_date');
            $table->enum('status', ['draft', 'issued'])->default('draft');
            $table->text('notes')->nullable();
            $table->json('customer_snapshot');
            $table->json('organization_snapshot');
            $table->string('issuer_name')->nullable();
            $table->decimal('total_amount', 16, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'status']);
        });
        Schema::create('billing_notice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('water_bill_id')->constrained()->restrictOnDelete();
            $table->string('billing_period');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['billing_notice_id', 'water_bill_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_notice_items');
        Schema::dropIfExists('billing_notices');
    }
};
