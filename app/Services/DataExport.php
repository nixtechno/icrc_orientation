<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

/**
 * A copy of the programme's records for offline analysis: one CSV per table in a ZIP. Secrets and the most personal
 * fields never leave the server: passwords, tokens and hashes, badge and print codes, device keys, network addresses,
 * phone numbers, the encrypted profile, uploaded file paths and badge snapshots.
 */
class DataExport
{
    /** The tables that carry programme records; framework tables (cache, jobs, sessions) and the audit log are left out. */
    public const TABLES = [
        'programmes', 'programme_weeks', 'programme_days', 'programme_sessions', 'users', 'enrolments', 'facilitators', 'facilitator_session',
        'invitations', 'badges', 'daily_attendance', 'attendance_audit_logs', 'activities', 'activity_assignments', 'assessment_groups',
        'assessment_group_user', 'questions', 'submissions', 'assessment_feedback', 'resources', 'announcements', 'session_questions',
        'session_answers', 'training_feedback', 'programme_survey_responses', 'paper_exams', 'paper_exam_scores',
    ];

    /** Columns that are never exported, whatever table they are in. */
    public const WITHHELD = '/password|token|secret|hash|remember|credential|public_key|^profile$|qr_code|print_code|collection_code|ip_address|user_agent|^path$|^payload$|snapshot|phone|^settings$/';

    /** Writes the ZIP to a temporary file and returns its path, with a README listing each table and what was withheld. */
    public function write(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'scodex-export-');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $notes = ['ICRC SCODEX 2026 data export, '.now(Access::programme()->timezone)->format('j F Y, H:i'), '', 'Table: rows exported (columns withheld)'];
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $all = Schema::getColumnListing($table);
            $columns = array_values(array_filter($all, fn ($c) => ! preg_match(self::WITHHELD, $c)));
            $withheld = array_diff($all, $columns);
            $csv = fopen('php://temp', 'w+');
            fputcsv($csv, $columns);
            $count = 0;
            $order = in_array('id', $columns, true) ? 'id' : $columns[0];
            foreach (DB::table($table)->select($columns)->orderBy($order)->cursor() as $row) {
                fputcsv($csv, array_map(fn ($value) => is_bool($value) ? (int) $value : $value, (array) $row));
                $count++;
            }
            rewind($csv);
            $zip->addFromString($table.'.csv', stream_get_contents($csv));
            fclose($csv);
            $notes[] = $table.': '.$count.($withheld ? ' ('.implode(', ', $withheld).')' : '');
        }
        $zip->addFromString('README.txt', implode("\n", $notes)."\n");
        $zip->close();

        return $file;
    }
}
