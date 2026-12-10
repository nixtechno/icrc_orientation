<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records the final examination written on paper on Tuesday 8 December 2026. The markers' sheet named people only,
     * so each row was matched to a portal account and the matches were confirmed by the programme team before this was
     * written. A row is saved only when the account still has the name it was matched to, so the scores can never land
     * on a different person in another copy of the database.
     */
    public function up(): void
    {
        $programme = DB::table('programmes')->where('code', 'ICRC-2026')->first();
        if (! $programme || ! Schema::hasTable('paper_exam_scores')) {
            return;
        }
        $title = 'Final examination';
        if (DB::table('paper_exams')->where('programme_id', $programme->id)->where('title', $title)->whereDate('taken_on', '2026-12-08')->exists()) {
            return;
        }
        $rows = [];
        $h = fopen(database_path('data/paper-exam-2026-12-08.csv'), 'r');
        $header = fgetcsv($h);
        while (($line = fgetcsv($h)) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($h);
        $names = DB::table('users')->whereIn('id', array_column($rows, 'user_id'))->pluck('name', 'id');
        $rows = array_filter($rows, fn ($row) => ($names[(int) $row['user_id']] ?? null) === $row['portal_name']);
        if (! $rows) {
            return;
        }

        DB::transaction(function () use ($programme, $title, $rows) {
            $now = now();
            $exam = DB::table('paper_exams')->insertGetId(['slug' => \App\Support\PublicSlug::make('paper_exams', ['title' => $title]), 'programme_id' => $programme->id, 'title' => $title, 'taken_on' => '2026-12-08', 'created_at' => $now, 'updated_at' => $now]);
            foreach ($rows as $row) {
                DB::table('paper_exam_scores')->insert(['paper_exam_id' => $exam, 'user_id' => (int) $row['user_id'], 'score' => round((float) $row['score'], 2), 'written_name' => $row['written_name'], 'created_at' => $now, 'updated_at' => $now]);
            }
        });
    }

    public function down(): void
    {
        $programme = DB::table('programmes')->where('code', 'ICRC-2026')->first();
        if ($programme && Schema::hasTable('paper_exams')) {
            DB::table('paper_exams')->where('programme_id', $programme->id)->where('title', 'Final examination')->whereDate('taken_on', '2026-12-08')->delete();
        }
    }
};
