<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scale_products', fn (Blueprint $t) => $t->string('plu', 5)->nullable()->change());
    }

    public function down(): void
    { /* Existing live-weighing products may have no reference. */
    }
};
