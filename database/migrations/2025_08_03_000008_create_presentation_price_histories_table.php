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
        Schema::create('presentation_price_histories', function (Blueprint $table) {
            $table->id('priceHistoryId');
            $table->unsignedBigInteger('presentationId');
            $table->decimal('price', 10, 2);
            $table->string('source', 32)->default('manual');
            $table->unsignedBigInteger('idPDetail')->nullable();
            $table->timestampsTz();

            $table->index(['presentationId', 'priceHistoryId']);
            $table->foreign('presentationId')->references('presentationId')->on('product_presentations')->onDelete('cascade');
            $table->foreign('idPDetail')->references('idPDetail')->on('purchase_details')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presentation_price_histories');
    }
};
