<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_tier_membership_tier', function (Blueprint $table) {
            $table->foreignId('exam_tier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_tier_id')->constrained()->cascadeOnDelete();
            $table->primary(['exam_tier_id', 'membership_tier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_tier_membership_tier');
    }
};
