<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scale_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('plu', 5)->nullable()->unique();
            $t->string('mass_unit', 2);
            $t->timestamps();
        });
        Permissions::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('scale_products');
    }
};
