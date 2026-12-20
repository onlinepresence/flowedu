<?php

declare(strict_types=1);

namespace App\Livewire\Student;

use App\Actions\Students\ActivateStudentDashboardAction;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Review page: the student sees everything on file, confirms, and activates.
 * Imported students are confirmed and let in; self-registered students must
 * already be approved by the school.
 */
class StudentSetupStatusPage extends Component
{
    public bool $confirmDetails = false;

    public function mount(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $student = $user->student;

        if ($student === null) {
            $this->redirect(route('student.setup.personal'));

            return;
        }

        if ($student->approved && ! $student->is_new) {
            $this->redirect(route('student.dashboard'));
        }
    }

    public function activate(ActivateStudentDashboardAction $action): void
    {
        /** @var Student|null $student */
        $student = auth()->user()->student;
        if ($student === null) {
            return;
        }

        if ($student->imported_at !== null && ! $this->confirmDetails) {
            $this->addError('activate', __('Please confirm that your details are correct first.'));

            return;
        }

        try {
            $action->execute($student);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());

            return;
        }

        session()->flash('status', __('Admission process successfully completed'));
        $this->redirect(route('student.dashboard'), navigate: true);
    }

    public function render(): View
    {
        /** @var Student|null $student */
        $student = auth()->user()->student;
        $student?->loadMissing(['program.department', 'department', 'hall', 'parentGuardians', 'user']);

        return view('livewire.student.student-setup-status-page', [
            'student' => $student,
            'guardianComplete' => $student?->parentGuardians->isNotEmpty() ?? false,
            'isImported' => $student?->imported_at !== null,
        ])->layout('components.layouts.student', ['title' => __('Review your details')]);
    }
}
