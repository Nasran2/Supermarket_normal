<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partner_profit_rates')) {
            Schema::create('partner_profit_rates', function (Blueprint $t) {
                $t->id();
                $t->foreignId('partner_id')->constrained()->restrictOnDelete();
                $t->date('effective_from')->index();
                $t->decimal('percentage', 5, 2);
                $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
                $t->timestamps();
                $t->unique(['partner_id', 'effective_from'], 'partner_rate_date_unique');
            });
        }
        if (! Schema::hasTable('partner_profit_adjustments')) {
            Schema::create('partner_profit_adjustments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('partner_id')->constrained()->restrictOnDelete();
                $t->uuid('request_token')->unique();
                $t->date('transaction_date')->index();
                $t->decimal('amount', 16, 2);
                $t->text('reason');
                $t->foreignId('user_id')->constrained()->restrictOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_profit_adjustments');
        Schema::dropIfExists('partner_profit_rates');
    }
};
