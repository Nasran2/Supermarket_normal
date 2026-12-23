<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->restrictOnDelete();
            $t->date('paid_on')->index();
            $t->decimal('amount', 16, 2);
            $t->string('reference', 150)->nullable();
            $t->text('notes')->nullable();
            $t->uuid('request_token')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->index(['agent_id', 'paid_on'], 'agent_payment_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_payments');
    }
};
