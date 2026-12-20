<div class="mx-auto max-w-3xl space-y-6">
    <x-college.stepper :current="3" />

    <x-card class="overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50/50 px-6 py-4 dark:border-gray-700 dark:bg-gray-800/50">
            <h1 class="text-lg font-bold text-gray-900 dark:text-white">{{ __('Review your details') }}</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ __('Check everything below, update anything that is wrong, then activate your dashboard.') }}
            </p>
        </div>

        <div class="space-y-6 p-6">
            @if ($student->rejected)
                <div class="flex flex-col items-center space-y-4 rounded-xl border border-red-200/50 bg-red-50/50 p-8 text-center dark:border-red-900/50 dark:bg-red-950/20">
                    <div class="flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-red-600 shadow-sm dark:bg-red-900/40 dark:text-red-400">
                        <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </div>
                    <div class="space-y-2">
                        <h2 class="text-lg font-bold text-red-800 dark:text-red-300">{{ __('Admission Application Not Successful') }}</h2>
                        <p class="mx-auto max-w-md text-sm text-gray-600 dark:text-gray-400">
                            {{ __('Thank you for your interest. After reviewing your application, we are unable to offer you admission at this time.') }}
                        </p>
                    </div>
                    <div class="w-full rounded-lg border border-red-200 bg-white/70 p-4 text-left dark:border-red-800 dark:bg-gray-900/40">
                        <p class="text-xs font-bold uppercase tracking-wider text-red-700 dark:text-red-300">{{ __('Reason for decision') }}</p>
                        <p class="mt-2 whitespace-pre-line text-sm font-medium text-red-900 dark:text-red-100">{{ $student->rejection_reason }}</p>
                    </div>
                </div>
            @elseif (! $student->approved && ! $isImported)
                <div class="flex flex-col items-center space-y-4 rounded-xl border border-amber-200/50 bg-amber-50/50 p-8 text-center dark:border-amber-900/50 dark:bg-amber-950/20">
                    <div class="flex h-16 w-16 animate-pulse items-center justify-center rounded-full bg-amber-100 text-amber-600 shadow-sm dark:bg-amber-900/40 dark:text-amber-400">
                        <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="space-y-2">
                        <h2 class="text-lg font-bold text-amber-800 dark:text-amber-300">{{ __('Admission Pending Review') }}</h2>
                        <p class="mx-auto max-w-md text-sm text-gray-600 dark:text-gray-400">
                            {{ __('Your application is being reviewed. You will be notified once a decision is made. You can still update your details in the meantime.') }}
                        </p>
                    </div>
                </div>
            @else
                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                    <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        @foreach ([
                            __('Full name') => trim(implode(' ', array_filter([$student->lastname, $student->firstname, $student->othernames]))),
                            __('Index number') => $student->index_number,
                            __('Program') => $student->program?->name,
                            __('Department') => $student->department?->name ?? $student->program?->department?->name,
                            __('Hall of residence') => $student->hall?->name,
                            __('Level') => $student->current_year,
                            __('Gender') => $student->gender,
                            __('Date of birth') => $student->date_of_birth?->format('M j, Y'),
                            __('Phone') => $student->phone_number,
                            __('Email') => $student->user?->email ?: '—',
                            __('Address') => $student->contact_address ?: '—',
                        ] as $label => $value)
                            <div>
                                <span class="text-gray-500 dark:text-gray-400">{{ $label }}:</span>
                                <span class="block font-bold text-gray-900 dark:text-white">{{ $value ?: '—' }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-4 flex flex-wrap gap-3 border-t border-gray-100 pt-4 text-sm dark:border-gray-700/60">
                        <a href="{{ route('student.setup.personal') }}" wire:navigate class="font-semibold text-purple-600 hover:underline dark:text-purple-400">{{ __('Edit personal details') }}</a>
                        <a href="{{ route('student.setup.guardian') }}" wire:navigate class="font-semibold text-purple-600 hover:underline dark:text-purple-400">{{ __('Edit guardians') }}</a>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Parent / guardian') }}</h3>
                        <a href="{{ route('student.setup.guardian') }}" wire:navigate class="text-xs font-semibold text-purple-600 hover:underline dark:text-purple-400">{{ __('Add / edit') }}</a>
                    </div>
                    @if ($guardianComplete)
                        <ul class="mt-2 space-y-2 text-sm">
                            @foreach ($student->parentGuardians as $guardian)
                                <li class="flex flex-wrap items-center gap-x-3">
                                    <span class="font-semibold text-gray-900 dark:text-white">{{ $guardian->name }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">{{ $guardian->relationship }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">{{ $guardian->phone_number }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 text-sm text-amber-700 dark:text-amber-400">
                            {{ __('Add at least one guardian before activating your dashboard.') }}
                        </p>
                    @endif
                </div>

                @if ($isImported)
                    <label class="flex items-start gap-3 rounded-lg bg-gray-50 p-4 text-sm dark:bg-gray-900/40">
                        <input type="checkbox" wire:model="confirmDetails" class="mt-0.5 rounded border-gray-300 text-purple-600 focus:ring-purple-500 dark:border-gray-600 dark:bg-gray-900">
                        <span class="text-gray-700 dark:text-gray-300">
                            {{ __('I confirm the information above is correct. Activating my dashboard accepts these details.') }}
                        </span>
                    </label>
                @endif

                @error('activate')
                    <p class="text-sm font-semibold text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                <div class="mx-auto w-full max-w-xs">
                    <x-college-submit-button
                        action="activate"
                        class="w-full justify-center py-3 text-base shadow-lg shadow-purple-500/10"
                        :disabled="! $guardianComplete || ($isImported && ! $confirmDetails)"
                    >
                        {{ __('Activate dashboard') }}
                    </x-college-submit-button>
                </div>
            @endif
        </div>
    </x-card>

    <div class="flex items-center justify-between border-t border-gray-200 pt-6 dark:border-gray-700">
        <a href="{{ route('student.setup.guardian') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-200">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            {{ __('Back to Step 2') }}
        </a>
    </div>
</div>
