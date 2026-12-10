<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Exams written on paper at the venue and marked by hand. Only the final percentage is recorded, from the
        // spreadsheet the markers return, so a paper exam has no questions on the portal.
        if (! Schema::hasTable('paper_exams')) {
            Schema::create('paper_exams', function (Blueprint $table) {
                $table->id();
                $table->string('slug')->nullable()->unique();
                $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
                $table->string('title');
                $table->date('taken_on');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('paper_exam_scores')) {
            Schema::create('paper_exam_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('paper_exam_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->decimal('score', 5, 2);
                // The name as the markers wrote it, so a match can be checked against the original sheet later.
                $table->string('written_name')->nullable();
                $table->timestamps();
                $table->unique(['paper_exam_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_exam_scores');
        Schema::dropIfExists('paper_exams');
    }
};
