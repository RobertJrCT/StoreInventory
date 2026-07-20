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
            $table->decimal('presentationPrice', 10, 2);
            $table->integer('quantityPerParent')->nullable();
            $table->timestampsTz();

            $table->foreign('productId')->references('productId')->on('products')->onDelete('cascade');
            $table->foreign('parentId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->foreign('presentationId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            $table->foreign('presentationId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
        });

        Schema::table('inventory', function (Blueprint $table) {
            $table->foreign('presentationId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory', function (Blueprint $table) {
            $table->dropForeign(['presentationId']);
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->dropForeign(['presentationId']);
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            $table->dropForeign(['presentationId']);
        });

        Schema::dropIfExists('product_presentations');
    }
};
