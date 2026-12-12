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
        Schema::create('product_presentations', function (Blueprint $table) {
            $table->id('presentationId');
            $table->unsignedBigInteger('productId');
            $table->unsignedBigInteger('parentId')->nullable();
            $table->string('presentationType');
            $table->string('barcode', 64)->nullable()->unique();
            $table->integer('quantityPerParent')->nullable();
            $table->timestampsTz();

            $table->foreign('productId')->references('productId')->on('products')->onDelete('cascade');
            $table->foreign('parentId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_presentations');
    }
};
