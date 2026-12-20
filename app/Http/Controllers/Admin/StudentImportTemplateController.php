<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hall;
use App\Models\Program;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Student import template: sheet 1 = the columns, sheet 2 = reference names
 * (programs and halls are matched by NAME, never by ID).
 */
class StudentImportTemplateController extends Controller
{
    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('students');
        $sheet->fromArray([
            'index_number', 'lastname', 'firstname', 'othernames', 'email',
            'phone_number', 'gender', 'date_of_birth', 'program', 'hall', 'level',
        ], null, 'A1');
        $sheet->fromArray([
            '0123456789', 'Mensah', 'Kwame', 'Kofi', 'kwame@example.com',
            '0241234567', 'male', '2003-05-14', 'Example Program', 'Example Hall', '100',
        ], null, 'A2');
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);

        $reference = $spreadsheet->createSheet();
        $reference->setTitle('reference');
        $reference->fromArray(['Programs', 'Halls'], null, 'A1');

        $programs = Program::query()->orderBy('name')->pluck('name')->all();
        $halls = Hall::query()->orderBy('name')->pluck('name')->all();
        $max = max(count($programs), count($halls));
        for ($i = 0; $i < $max; $i++) {
            $reference->setCellValue('A'.($i + 2), $programs[$i] ?? '');
            $reference->setCellValue('B'.($i + 2), $halls[$i] ?? '');
        }
        $reference->getStyle('A1:B1')->getFont()->setBold(true);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, 'students_import_template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
