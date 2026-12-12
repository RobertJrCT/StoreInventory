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
        Schema::create('product_supplier', function (Blueprint $table) {
            $table->unsignedBigInteger('productId');
            $table->unsignedBigInteger('supplierId');
            $table->timestampsTz();

            $table->primary(['productId', 'supplierId']);
            $table->foreign('productId')->references('productId')->on('products')->onDelete('cascade');
            $table->foreign('supplierId')->references('supplierId')->on('suppliers')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_supplier');
    }
};
