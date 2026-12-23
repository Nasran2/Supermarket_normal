<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150)->index();
            $t->string('phone', 40)->nullable();
            $t->string('email', 150)->nullable();
            $t->text('address')->nullable();
            $t->text('notes')->nullable();
            $t->enum('commission_type', ['PERCENT', 'FIXED'])->default('PERCENT');
            $t->decimal('commission_value', 16, 2)->default(0);
            $t->boolean('active')->default(true)->index();
            $t->timestamps();
        });
        Schema::table('sales', fn (Blueprint $t) => $t->foreignId('agent_id')->nullable()->constrained()->restrictOnDelete());
        Permissions::install();
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $t) => $t->dropConstrainedForeignId('agent_id'));
        Schema::dropIfExists('agents');
    }
};
