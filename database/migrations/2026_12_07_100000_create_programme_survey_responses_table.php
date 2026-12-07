<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Answers to the one-time end-of-programme survey; one response per person, keyed by question. Answers are saved as
        // they are given, so a person can finish on another day or device; submitted_at is set once they send it.
        if (! Schema::hasTable('programme_survey_responses')) {
            Schema::create('programme_survey_responses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->json('answers');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
                $table->unique(['programme_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_survey_responses');
    }
};
