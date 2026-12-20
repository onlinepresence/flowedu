<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Student extends Model
{
    protected $casts = [
        'date_of_birth' => 'date',
        'admission_date' => 'date',
        'graduated' => 'boolean',
        'is_new' => 'boolean',
        'approved' => 'boolean',
        'rejected' => 'boolean',
        'rejected_at' => 'datetime',
        'imported_at' => 'datetime',
    ];

    public function isImported(): bool
    {
        return $this->imported_at !== null;
    }

    /**
     * Active students for communication: approved, not graduated/rejected,
     * activated, active account, and not currently suspended (an open
     * disciplinary record: not returned, return date null or in the future).
     */
    public function scopeCommunicationActive(Builder $query): Builder
    {
        return $query
            ->where('approved', true)
            ->where('graduated', false)
            ->where('rejected', false)
            ->where('is_new', false)
            ->whereHas('user', fn (Builder $q) => $q->where('active', true))
            ->whereNotExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('disciplinary_records')
                    ->whereColumn('disciplinary_records.index_number', 'students.index_number')
                    ->where('disciplinary_records.return_status', false)
                    ->where(function ($w): void {
                        $w->whereNull('disciplinary_records.return_date')
                            ->orWhereDate('disciplinary_records.return_date', '>=', now()->toDateString());
                    });
            });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    public function academicInformation(): HasMany
    {
        return $this->hasMany(AcademicInformation::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function parentGuardians(): HasMany
    {
        return $this->hasMany(ParentGuardian::class);
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function medicalHistory(): HasOne
    {
        return $this->hasOne(MedicalHistory::class);
    }

    public function clearances(): HasMany
    {
        return $this->hasMany(StudentClearance::class);
    }

    public function legacyPayments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scholarshipRecipients(): HasMany
    {
        return $this->hasMany(ScholarshipRecipient::class);
    }

    public function supervisions(): HasMany
    {
        return $this->hasMany(TeachingPracticeSupervision::class);
    }
}
