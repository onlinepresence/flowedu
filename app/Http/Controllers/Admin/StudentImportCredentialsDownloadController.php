<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * One-time credentials CSV for an import: only the admin who ran the import
 * can download it, and only for a limited time (pruned by sms:prune).
 */
class StudentImportCredentialsDownloadController extends Controller
{
    public function __invoke(string $token): BinaryFileResponse
    {
        abort_unless(auth()->user()?->canAdmin('admin.nav_students_index') ?? false, 403);
        abort_unless(preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $token) === 1, 404);

        $relative = 'student-credentials/'.auth()->id().'/'.$token.'.csv';
        $disk = Storage::disk('local');

        abort_unless($disk->exists($relative), 404);

        return response()->download($disk->path($relative), 'student_credentials.csv');
    }
}
