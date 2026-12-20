<div class="mx-auto max-w-7xl space-y-6">
    @if (session('status'))
        <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800 dark:border-green-900/40 dark:bg-green-950/40 dark:text-green-200" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if ($token === '')
        <x-card>
            <div class="space-y-5 p-1">
                <div>
                    <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ __('Upload a student spreadsheet') }}</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Required columns: :cols. Optional: othernames, email.', ['cols' => implode(', ', \App\Services\Students\StudentSpreadsheetImportService::REQUIRED_COLUMNS)]) }}
                    </p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Program and hall are matched by name. Level is required (100–400).') }}
                    </p>
                    <a href="{{ route('admin.students.import-template') }}" class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-purple-600 underline hover:text-purple-500 dark:text-purple-400">
                        <i class="fa-solid fa-download"></i>{{ __('Download template') }}
                    </a>
                </div>

                <x-filepond
                    field="importPath"
                    purpose="student_import"
                    :label="__('Spreadsheet (CSV, XLSX, XLS)')"
                    accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                />

                <div class="flex justify-end">
                    <x-college.button variant="primary" wire:click="parse" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="parse"><i class="fa-solid fa-table-list mr-1"></i>{{ __('Review file') }}</span>
                        <span wire:loading wire:target="parse"><i class="fa-solid fa-spinner fa-spin mr-1"></i>{{ __('Parsing…') }}</span>
                    </x-college.button>
                </div>
            </div>
        </x-card>
    @else
        <div class="grid grid-cols-2 gap-3 md:grid-cols-6">
            @foreach ([
                'total' => __('Rows'),
                'ready' => __('Ready'),
                'errors' => __('With errors'),
                'emails' => __('Emails'),
                'sms' => __('SMS recipients'),
                'credits' => __('Est. credits'),
            ] as $key => $label)
                <div class="rounded-xl border border-gray-200 bg-white p-3 text-center shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $summary[$key] }}</p>
                    <p class="text-3xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        @if ($capBlocked)
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900/40 dark:bg-red-950/40 dark:text-red-200">
                <i class="fa-solid fa-triangle-exclamation mr-1"></i>{{ $capMessage }}
            </div>
        @endif

        <x-card class="overflow-hidden">
            <div class="space-y-4 p-1">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-2 text-sm">
                        <label class="flex items-center gap-2 {{ $mailAvailable ? '' : 'opacity-50' }}">
                            <input type="checkbox" wire:model.live="sendEmail" @disabled(! $mailAvailable) class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 dark:border-gray-600 dark:bg-gray-900">
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ __('Email credentials to students with an email') }}</span>
                            @unless ($mailAvailable)
                                <span class="text-xs text-gray-500">({{ __('mail not configured') }})</span>
                            @endunless
                        </label>
                        <label class="flex items-center gap-2 {{ $smsAvailable ? '' : 'opacity-50' }}">
                            <input type="checkbox" wire:model.live="sendSms" @disabled(! $smsAvailable) class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 dark:border-gray-600 dark:bg-gray-900">
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ __('Send SMS credentials') }}</span>
                            <span class="text-xs text-gray-500">
                                @if ($smsAvailable)
                                    ({{ $summary['segments'] }} {{ __('credit(s)/recipient → ~:credits', ['credits' => $summary['credits']]) }})
                                @else
                                    ({{ __('SMS not configured') }})
                                @endif
                            </span>
                        </label>
                    </div>
                    <div class="flex gap-2">
                        <x-college.button variant="secondary" wire:click="cancelReview">{{ __('Cancel') }}</x-college.button>
                        <x-college.button variant="primary" wire:click="import" wire:loading.attr="disabled" :disabled="$imported || $capBlocked || $summary['ready'] === 0">
                            <span wire:loading.remove wire:target="import"><i class="fa-solid fa-cloud-arrow-up mr-1"></i>{{ __('Import :n row(s)', ['n' => $summary['ready']]) }}</span>
                            <span wire:loading wire:target="import"><i class="fa-solid fa-spinner fa-spin mr-1"></i>{{ __('Importing…') }}</span>
                        </x-college.button>
                    </div>
                </div>

                <x-input-error :messages="$errors->get('import')" />

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Include') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Row') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Index') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Name') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Program') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Level') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Email') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Phone') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            @foreach ($pageRows as $row)
                                @php($hasErrors = ($row['errors'] ?? []) !== [])
                                @php($rowNumber = (int) ($row['excel_row'] ?? 0))
                                <tr class="{{ $hasErrors ? 'bg-red-50/40 dark:bg-red-950/10' : '' }}">
                                    <td class="px-3 py-2">
                                        <input
                                            type="checkbox"
                                            @checked(! isset($excluded[(string) $rowNumber]))
                                            wire:click="toggleExclude({{ $rowNumber }})"
                                            class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 dark:border-gray-600 dark:bg-gray-900"
                                        >
                                    </td>
                                    <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $rowNumber }}</td>
                                    <td class="px-3 py-2 font-mono text-gray-900 dark:text-gray-100">{{ $row['data']['index_number'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-900 dark:text-gray-100">
                                        {{ trim(implode(' ', array_filter([$row['data']['lastname'] ?? '', $row['data']['firstname'] ?? '', $row['data']['othernames'] ?? '']))) }}
                                    </td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $row['data']['program'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $row['data']['level'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $row['data']['email'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $row['data']['phone_number'] ?? '' }}</td>
                                    <td class="px-3 py-2">
                                        @if ($hasErrors)
                                            <details>
                                                <summary class="cursor-pointer text-xs font-semibold text-red-700 dark:text-red-300">{{ __(':n error(s)', ['n' => count($row['errors'])]) }}</summary>
                                                <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs text-red-700 dark:text-red-300">
                                                    @foreach ($row['errors'] as $error)
                                                        <li>{{ $error }}</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @else
                                            <span class="rounded bg-green-100 px-1.5 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-900/40 dark:text-green-300">{{ __('Ready') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between text-sm text-gray-600 dark:text-gray-400">
                    <span>{{ __('Page :p of :t (:n rows)', ['p' => $currentPage, 't' => $totalPages, 'n' => $totalRows]) }}</span>
                    <div class="flex gap-2">
                        <x-college.button variant="secondary" wire:click="previousPage" :disabled="$currentPage <= 1">{{ __('Previous') }}</x-college.button>
                        <x-college.button variant="secondary" wire:click="nextPage({{ $totalPages }})" :disabled="$currentPage >= $totalPages">{{ __('Next') }}</x-college.button>
                    </div>
                </div>
            </div>
        </x-card>

        @if ($imported)
            <x-card>
                <div class="space-y-4 p-1">
                    <div class="flex flex-wrap items-center gap-4">
                        <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ __('Import result') }}</h2>
                        <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-900/40 dark:text-green-300">{{ __(':n created', ['n' => $created]) }}</span>
                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-300">{{ __(':n skipped', ['n' => $skipped]) }}</span>
                    </div>

                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Students log in with their index number and the temporary password, then change it and finish onboarding.') }}
                    </p>

                    @if ($credentialsToken !== '')
                        <a href="{{ route('admin.students.import.credentials', ['token' => $credentialsToken]) }}" class="inline-flex items-center gap-2 rounded-lg bg-purple-600 px-4 py-2 text-sm font-semibold text-white hover:bg-purple-500">
                            <i class="fa-solid fa-download"></i>{{ __('Download credentials CSV') }}
                        </a>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Available for a limited time. Keep it safe: it contains temporary passwords.') }}</p>
                    @endif

                    @if ($importErrors !== [])
                        <details class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                            <summary class="cursor-pointer font-semibold">{{ __(':n row error(s) — click to expand', ['n' => count($importErrors) + $errorOverflow]) }}</summary>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach ($importErrors as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            @if ($errorOverflow > 0)
                                <p class="mt-2 text-xs">{{ __('…and :n more.', ['n' => $errorOverflow]) }}</p>
                            @endif
                        </details>
                    @endif
                </div>
            </x-card>
        @endif
    @endif
</div>
