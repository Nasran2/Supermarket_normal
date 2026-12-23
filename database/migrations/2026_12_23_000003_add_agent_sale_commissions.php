<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', fn (Blueprint $t) => $t->string('commission_basis', 10)->default('BILL'));
        Schema::create('agent_sale_commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained()->restrictOnDelete();
            $t->foreignId('sale_id')->constrained()->restrictOnDelete();
            // Null snapshots identify earlier referral-only records, whose historical rate is unknown.
            $t->string('commission_type', 10)->nullable();
            $t->string('commission_basis', 10)->nullable();
            $t->decimal('commission_value', 16, 2)->nullable();
            $t->decimal('bill_amount', 16, 2)->default(0);
            $t->decimal('profit_amount', 16, 2)->default(0);
            $t->decimal('base_amount', 16, 2)->default(0);
            $t->decimal('amount', 16, 2)->default(0);
            $t->timestamp('allocated_at')->nullable();
            $t->timestamps();
            $t->unique(['sale_id', 'agent_id'], 'agent_sale_once');
        });
        Schema::create('agent_commission_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_sale_commission_id')->constrained()->restrictOnDelete();
            $t->date('entry_date')->index();
            $t->string('event_key', 100);
            $t->string('description', 255);
            $t->decimal('amount', 16, 2);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['agent_sale_commission_id', 'event_key'], 'agent_commission_event_once');
        });
        DB::table('sales')->whereNotNull('agent_id')->orderBy('id')->chunkById(500, function ($rows) {
            DB::table('agent_sale_commissions')->insert($rows->map(fn ($sale) => ['sale_id' => $sale->id, 'agent_id' => $sale->agent_id, 'created_at' => $sale->created_at ?? $sale->sold_at, 'updated_at' => $sale->updated_at ?? $sale->sold_at])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_commission_entries');
        Schema::dropIfExists('agent_sale_commissions');
        Schema::table('agents', fn (Blueprint $t) => $t->dropColumn('commission_basis'));
    }
};
