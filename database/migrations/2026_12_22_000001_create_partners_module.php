<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partners')) {
            Schema::create('partners', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150)->index();
                $t->string('phone', 40)->nullable();
                $t->string('email', 150)->nullable();
                $t->text('address')->nullable();
                $t->text('notes')->nullable();
                $t->decimal('profit_percentage', 5, 2)->default(0);
                $t->boolean('active')->default(true)->index();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('partner_profit_batches')) {
            Schema::create('partner_profit_batches', function (Blueprint $t) {
                $t->id();
                $t->uuid('request_token')->unique();
                $t->date('period_start');
                $t->date('period_end');
                $t->date('transaction_date')->index();
                $t->decimal('amount', 16, 2);
                $t->string('source')->default('MANUAL');
                $t->text('notes')->nullable();
                $t->foreignId('user_id')->constrained()->restrictOnDelete();
                $t->timestamps();
                $t->index(['period_start', 'period_end']);
            });
        }
        foreach (['partner_capital_transactions', 'partner_profit_transactions'] as $table) {
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (Blueprint $t) use ($table) {
                    $t->id();
                    $t->foreignId('partner_id')->constrained()->restrictOnDelete();
                    $t->uuid('request_token')->unique();
                    $t->date('transaction_date')->index();
                    $t->enum('type', $table === 'partner_capital_transactions' ? ['INVESTMENT', 'WITHDRAWAL'] : ['ALLOCATION', 'PAYOUT']);
                    $t->decimal('amount', 16, 2);
                    $t->text('notes')->nullable();
                    $t->foreignId('user_id')->constrained()->restrictOnDelete();
                    if ($table === 'partner_profit_transactions') {
                        $t->foreignId('partner_profit_batch_id')->nullable()->constrained()->restrictOnDelete();
                        $t->decimal('percentage', 5, 2)->nullable();
                        $t->unique(['partner_profit_batch_id', 'partner_id'], 'partner_profit_batch_partner_unique');
                    }
                    $t->timestamps();
                    $t->index(['partner_id', 'transaction_date']);
                });
            }

            // MySQL keeps successful DDL after a later statement fails. Repair
            // missing indexes on retry without recreating tables or deleting rows.
            $indexes = [
                [['request_token'], $table.'_request_token_unique', true],
                [['transaction_date'], $table.'_transaction_date_index', false],
                [['partner_id', 'transaction_date'], $table.'_partner_id_transaction_date_index', false],
            ];
            if ($table === 'partner_profit_transactions') {
                $indexes[] = [['partner_profit_batch_id', 'partner_id'], 'partner_profit_batch_partner_unique', true];
            }
            foreach ($indexes as [$columns, $name, $unique]) {
                if (! Schema::hasIndex($table, $columns, $unique ? 'unique' : null)) {
                    Schema::table($table, fn (Blueprint $t) => $unique ? $t->unique($columns, $name) : $t->index($columns, $name));
                }
            }
        }
        DB::table('settings')->insertOrIgnore(['group' => 'partners', 'key' => 'partner_profit_sharing', 'value' => 'false', 'created_at' => now(), 'updated_at' => now()]);
        Permissions::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_profit_transactions');
        Schema::dropIfExists('partner_capital_transactions');
        Schema::dropIfExists('partner_profit_batches');
        Schema::dropIfExists('partners');
        DB::table('settings')->where('key', 'partner_profit_sharing')->delete();
        $ids = DB::table('permissions')->where('name', 'like', 'partners.%')->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
