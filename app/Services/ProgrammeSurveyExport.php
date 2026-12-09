<?php

namespace App\Services;

use App\Models\Programme;
use App\Models\ProgrammeSurvey;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The end-of-programme survey results as a workbook: a summary of every question, each sent response on its own row
 * without names, and the written answers listed by question. Drafts that were never sent are left out.
 */
class ProgrammeSurveyExport
{
    public function build(Programme $programme): Spreadsheet
    {
        $responses = ProgrammeSurvey::where('programme_id', $programme->id)->whereNotNull('submitted_at')->orderBy('id')->get();
        $questions = ProgrammeSurvey::summary($responses);
        $staff = Access::staff()->where('active', true)->count();
        $book = new Spreadsheet;
        $book->getProperties()->setTitle('ICRC SCODEX 2026 end-of-programme survey')->setCreator('SCODEX portal');

        $this->summary($book->getActiveSheet(), $questions, $responses->count(), $staff, $programme);
        $this->responses($book->createSheet(), $questions, $responses);
        $this->written($book->createSheet(), $questions);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function summary(Worksheet $sheet, $questions, int $sent, int $staff, Programme $programme): void
    {
        $sheet->setTitle('Summary');
        $sheet->setCellValue('A1', 'ICRC SCODEX 2026 end-of-programme survey');
        $sheet->setCellValue('A2', "Responses: {$sent} of {$staff} active staff (".($staff ? round(100 * $sent / $staff) : 0).'%). Answers are anonymous.');
        $sheet->setCellValue('A3', 'Generated '.now($programme->timezone)->format('j F Y, H:i').'. Ratings: 1 Poor, 2 Fair, 3 Good, 4 Very good, 5 Excellent.');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $row = 5;
        $this->header($sheet, $row, ['No.', 'Section', 'Question', 'Answered', 'Average (out of 5)', '1 Poor', '2 Fair', '3 Good', '4 Very good', '5 Excellent']);
        foreach ($questions->where('type', 'rating') as $q) {
            $sheet->fromArray([$q['number'], $q['section'], $q['text'], $q['answered'], $q['average'], ...array_values($q['counts'])], null, 'A'.++$row, true);
        }
        $sheet->getStyle('E6:E'.$row)->getNumberFormat()->setFormatCode('0.0');

        $row += 2;
        $this->header($sheet, $row, ['No.', 'Section', 'Question', 'Answered', 'Option', 'Count', 'Share']);
        foreach ($questions->where('type', 'choice') as $q) {
            foreach ($q['counts'] as $option => $count) {
                $sheet->fromArray([$q['number'], $q['section'], $q['text'], $q['answered'], $option, $count, $q['answered'] ? $count / $q['answered'] : 0], null, 'A'.++$row, true);
                $sheet->getStyle('G'.$row)->getNumberFormat()->setFormatCode('0%');
            }
        }

        $row += 2;
        $this->header($sheet, $row, ['No.', 'Section', 'Question', 'Answered']);
        foreach ($questions->where('type', 'text') as $q) {
            $sheet->fromArray([$q['number'], $q['section'], $q['text'], $q['answered']], null, 'A'.++$row, true);
        }
        $sheet->setCellValue('E'.$row, 'The answers are on the Written answers sheet.');

        foreach (['A' => 6, 'B' => 28, 'C' => 70, 'D' => 11, 'E' => 18, 'F' => 10, 'G' => 10, 'H' => 10, 'I' => 12, 'J' => 12] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getStyle('C:C')->getAlignment()->setWrapText(true);
    }

    private function responses(Worksheet $sheet, $questions, $responses): void
    {
        $sheet->setTitle('Responses');
        $this->header($sheet, 1, ['Response', ...$questions->map(fn ($q) => $q['number'].'. '.$q['text'])->values()->all()]);
        $row = 1;
        foreach ($responses->values() as $i => $response) {
            $row++;
            $sheet->setCellValue('A'.$row, $i + 1);
            $column = 2;
            foreach ($questions as $key => $q) {
                $value = $response->answers[$key] ?? null;
                $cell = Coordinate::stringFromColumnIndex($column++).$row;
                // Written answers are set as text so an answer such as "=1+1" is never read as a formula.
                $q['type'] === 'rating' ? $sheet->setCellValue($cell, $value) : $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }
        $last = Coordinate::stringFromColumnIndex($questions->count() + 1);
        $sheet->getStyle('A1:'.$last.'1')->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getRowDimension(1)->setRowHeight(75);
        $sheet->getColumnDimension('A')->setWidth(10);
        for ($c = 2; $c <= $questions->count() + 1; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(18);
        }
        $sheet->freezePane('B2');
    }

    private function written(Worksheet $sheet, $questions): void
    {
        $sheet->setTitle('Written answers');
        $this->header($sheet, 1, ['No.', 'Question', 'Answer']);
        $row = 1;
        foreach ($questions->where('type', 'text') as $q) {
            foreach ($q['answers'] as $answer) {
                $row++;
                $sheet->setCellValue('A'.$row, $q['number']);
                $sheet->setCellValue('B'.$row, $q['text']);
                $sheet->setCellValueExplicit('C'.$row, (string) $answer, DataType::TYPE_STRING);
            }
        }
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(48);
        $sheet->getColumnDimension('C')->setWidth(90);
        $sheet->getStyle('B:C')->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->freezePane('A2');
    }

    private function header(Worksheet $sheet, int $row, array $labels): void
    {
        $sheet->fromArray($labels, null, 'A'.$row, true);
        $range = 'A'.$row.':'.Coordinate::stringFromColumnIndex(count($labels)).$row;
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getFill()->setFillType('solid')->getStartColor()->setRGB('E8F0E8');
    }
}
