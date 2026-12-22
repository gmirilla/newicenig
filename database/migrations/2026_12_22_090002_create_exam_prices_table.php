<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3);
            $table->decimal('cost', 12, 2);
            $table->timestamps();

            $table->unique(['exam_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_prices');
    }
};
