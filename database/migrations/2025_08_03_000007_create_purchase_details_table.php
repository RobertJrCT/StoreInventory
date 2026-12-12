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
        Schema::create('purchase_details', function (Blueprint $table) {
            $table->id('idPDetail');
            $table->unsignedBigInteger('purchaseId');
            $table->unsignedBigInteger('presentationId');
            $table->unsignedBigInteger('supplierId');
            $table->integer('quantity');
            $table->decimal('unitPurchasePrice', 10, 2);
            $table->decimal('subtotalPDetail', 10, 2)->nullable();
            $table->decimal('recommendedSalePrice', 10, 2)->nullable();
            $table->timestampsTz();

            $table->foreign('purchaseId')->references('purchaseId')->on('purchases')->onDelete('cascade');
            $table->foreign('presentationId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
            $table->foreign('supplierId')->references('supplierId')->on('suppliers')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_details');
    }
};
