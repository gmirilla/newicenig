<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->foreignId('exam_tier_id')->nullable()->constrained()->nullOnDelete();
            // Point-in-time copy of the tier/exams/costs the applicant saw, so
            // later price edits don't rewrite what past emails and PDFs say.
            $table->json('exam_selection')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_memberships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exam_tier_id');
            $table->dropColumn('exam_selection');
        });
    }
};
