<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('name_ar')->nullable();
            $table->boolean('arabic_enabled')->default(true);
        });
        Schema::table('sale_items', fn (Blueprint $table) => $table->string('name_ar')->nullable());
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('name_ar'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['name_ar', 'arabic_enabled']));
    }
};
