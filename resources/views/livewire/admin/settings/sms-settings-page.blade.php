<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-wrap gap-1 border-b border-gray-100 pb-1 dark:border-gray-700/60">
        @foreach (['connection' => __('Connection'), 'events' => __('Events'), 'activity' => __('Activity')] as $key => $label)
            <button
                type="button"
                wire:click="$set('tab', '{{ $key }}')"
                class="px-4 py-2 text-sm transition focus:outline-none {{ $tab === $key ? 'border-b-2 border-purple-600 font-bold text-purple-600 dark:text-purple-400' : 'font-semibold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- CONNECTION --}}
    <div class="{{ $tab === 'connection' ? 'space-y-6' : 'hidden' }}">
        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('mNotify connection') }}</h3>
                    <span class="rounded px-2 py-0.5 text-3xs font-extrabold uppercase tracking-wider {{ $configured ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}">
                        {{ $configured ? __('Configured') : __('Not configured') }}
                    </span>
                </div>
                <dl class="mt-3 space-y-1 text-xs text-gray-600 dark:text-gray-400">
                    <div class="flex justify-between"><dt>{{ __('Sender ID') }}</dt><dd class="font-mono">{{ $senderId !== '' ? $senderId : '—' }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('API key') }}</dt><dd class="font-mono">{{ $hasKey ? $keyHint : '—' }}</dd></div>
                </dl>
                <div class="mt-4">
                    <x-college.button variant="secondary" wire:click="openSetup">
                        <i class="fa-solid fa-gear"></i>
                        {{ $configured ? __('Update credentials') : __('Set up SMS') }}
                    </x-college.button>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('SMS balance') }}</h3>
                    <button type="button" wire:click="refreshBalance" class="text-xs font-semibold text-purple-600 hover:underline dark:text-purple-400">
                        <i class="fa-solid fa-rotate mr-1"></i>{{ __('Refresh') }}
                    </button>
                </div>
                @if ($balance !== null)
                    <p class="mt-3 text-3xl font-bold text-gray-900 dark:text-white">{{ number_format($balance) }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('credits remaining') }}</p>
                @else
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ __('Balance unavailable.') }}</p>
                @endif
                @if ($balanceError !== '')
                    <p class="mt-2 rounded bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">{{ $balanceError }}</p>
                @endif
                @if ($balanceCheckedAt !== '')
                    <p class="mt-2 text-3xs text-gray-400">{{ __('Last checked') }}: {{ \Illuminate\Support\Carbon::parse($balanceCheckedAt)->diffForHumans() }}</p>
                @endif
            </div>
        </div>

        <form wire:submit="saveGeneral" x-data="{ smsOn: @js($enabled) }" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('Sending rules') }}</h3>
            <div class="mt-4 flex items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('Enable SMS sending') }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('SMS is only sent when this is on and the event below is enabled.') }}</p>
                </div>
                <label class="relative inline-flex cursor-pointer items-center">
                    <input type="checkbox" wire:model="enabled" x-on:change="smsOn = $event.target.checked" class="peer sr-only">
                    <div class="peer h-6 w-11 rounded-full bg-gray-200 after:absolute after:left-[2px] after:top-[2px] after:h-5 after:w-5 after:rounded-full after:border after:border-gray-300 after:bg-white after:transition-all after:content-[''] peer-checked:bg-purple-600 peer-checked:after:translate-x-full peer-checked:after:border-white dark:bg-gray-700"></div>
                </label>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="dailyCap" :value="__('Daily credit cap')" />
                    <x-text-input wire:model="dailyCap" id="dailyCap" type="number" min="0" class="mt-1 block w-full text-sm disabled:opacity-60" x-bind:disabled="! smsOn" />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('0 means unlimited. Applies across all events.') }}</p>
                    <x-input-error :messages="$errors->get('dailyCap')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="logRetentionDays" :value="__('Log retention (days)')" />
                    <x-text-input wire:model="logRetentionDays" id="logRetentionDays" type="number" min="1" max="365" class="mt-1 block w-full text-sm disabled:opacity-60" x-bind:disabled="! smsOn" />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Metadata-only SMS log; pruned daily.') }}</p>
                    <x-input-error :messages="$errors->get('logRetentionDays')" class="mt-1" />
                </div>
            </div>
            <div class="mt-4 flex justify-end">
                <x-college.button variant="primary" type="submit">{{ __('Save rules') }}</x-college.button>
            </div>
        </form>

        <form wire:submit="sendTest" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('Send a test SMS') }}</h3>
            <div class="mt-3 space-y-4">
                <div>
                    <x-input-label for="testPhone" :value="__('Phone number')" />
                    <x-text-input wire:model="testPhone" id="testPhone" type="text" placeholder="0241234567" class="mt-1 block w-full text-sm" />
                    <x-input-error :messages="$errors->get('testPhone')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="testMessage" :value="__('Message')" />
                    <x-textarea-input wire:model.live.debounce.300ms="testMessage" id="testMessage" rows="3" class="mt-1 block w-full text-sm"></x-textarea-input>
                    <x-input-error :messages="$errors->get('testMessage')" class="mt-1" />
                    @php($testCount = \App\Services\Sms\SmsSegments::count($testMessage))
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $testCount['length'] }} {{ __('chars') }} · {{ $testCount['segments'] }} {{ __('credit(s)') }}</p>
                </div>
            </div>
            @if ($testSent)
                <p class="mt-3 rounded px-3 py-2 text-xs {{ str_starts_with($testResult, 'Test SMS sent') ? 'bg-green-50 text-green-800 dark:bg-green-950/30 dark:text-green-300' : 'bg-red-50 text-red-800 dark:bg-red-950/30 dark:text-red-300' }}">{{ $testResult }}</p>
            @endif
            <div class="mt-4 flex justify-end">
                <x-college.button variant="secondary" type="submit">{{ __('Send test') }}</x-college.button>
            </div>
        </form>
    </div>

    {{-- EVENTS --}}
    <form wire:submit="saveEvents" class="{{ $tab === 'events' ? 'space-y-4' : 'hidden' }}">
        <p class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-400">
            <i class="fa-solid fa-circle-info mr-1"></i>
            {{ __('Caps are counted in SMS credits (one credit = one 160-character segment). A cap of 0 means unlimited; the smaller of the global and event caps applies.') }}
        </p>
        @php($grouped = collect($events)->groupBy('group'))
        @foreach ($grouped as $group => $items)
            <div wire:key="sms-group-{{ $group }}" class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="border-b border-gray-100 px-5 py-3 dark:border-gray-700/60">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $group }}</h3>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700/60">
                    @foreach ($items as $meta)
                        <div wire:key="sms-event-{{ $meta['key'] }}" class="flex flex-col gap-4 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $meta['label'] }}</p>
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-3xs font-semibold uppercase tracking-wide text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                        {{ $meta['audience'] === 'broadcast' ? __('Broadcast') : __('Direct') }}
                                    </span>
                                    <span class="rounded-full bg-purple-50 px-2 py-0.5 text-3xs font-semibold text-purple-700 dark:bg-purple-950/40 dark:text-purple-300">
                                        {{ $meta['segments'] }} {{ __('credit(s)/recipient') }}
                                    </span>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $meta['audience'] === 'broadcast' ? __('Active students only') : __('Sent to the specific recipient') }}
                                    · {{ __(':n credit(s) used today', ['n' => $meta['used']]) }}
                                </p>
                                @if ($meta['audience'] === 'broadcast')
                                    <p class="text-xs text-amber-700 dark:text-amber-400">
                                        <i class="fa-solid fa-triangle-exclamation mr-1"></i>{{ __('Large audiences consume many credits. Make sure your mNotify bundle is well loaded before enabling.') }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center gap-6">
                                <div class="w-32">
                                    <label for="cap-{{ $meta['key'] }}" class="block text-3xs font-bold uppercase tracking-wider text-gray-400">{{ __('Daily cap') }}</label>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <x-text-input wire:model="eventCaps.{{ $meta['key'] }}" id="cap-{{ $meta['key'] }}" type="number" min="0" class="block w-20 text-xs" />
                                        <span class="text-3xs text-gray-400">{{ __('credits') }}</span>
                                    </div>
                                </div>
                                <div class="flex flex-col items-center">
                                    <span class="text-3xs font-bold uppercase tracking-wider text-gray-400">{{ __('Send SMS') }}</span>
                                    <label class="relative mt-1.5 inline-flex cursor-pointer items-center">
                                        <input type="checkbox" wire:model="eventEnabled.{{ $meta['key'] }}" class="peer sr-only">
                                        <div class="peer h-6 w-11 rounded-full bg-gray-200 after:absolute after:left-[2px] after:top-[2px] after:h-5 after:w-5 after:rounded-full after:border after:border-gray-300 after:bg-white after:transition-all after:content-[''] peer-checked:bg-purple-600 peer-checked:after:translate-x-full peer-checked:after:border-white dark:bg-gray-700"></div>
                                    </label>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="flex justify-end">
            <x-college.button variant="primary" type="submit">{{ __('Save events') }}</x-college.button>
        </div>
    </form>

    {{-- ACTIVITY --}}
    <div class="{{ $tab === 'activity' ? '' : 'hidden' }}">
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3 dark:border-gray-700/60">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('Recent SMS activity') }}</h3>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Today') }}: {{ $usedToday }} {{ __('credit(s)') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900/50">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold uppercase tracking-wider text-gray-500">{{ __('Event') }}</th>
                            <th class="px-4 py-2 text-left font-semibold uppercase tracking-wider text-gray-500">{{ __('Recipients') }}</th>
                            <th class="px-4 py-2 text-left font-semibold uppercase tracking-wider text-gray-500">{{ __('Status') }}</th>
                            <th class="px-4 py-2 text-left font-semibold uppercase tracking-wider text-gray-500">{{ __('Credits') }}</th>
                            <th class="px-4 py-2 text-left font-semibold uppercase tracking-wider text-gray-500">{{ __('When') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @forelse ($recent as $row)
                            <tr>
                                <td class="px-4 py-2 font-mono text-gray-700 dark:text-gray-300">{{ $row->event }}</td>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-400">
                                    {{ $row->recipient_masked ?? $row->recipient_count }}
                                </td>
                                <td class="px-4 py-2">
                                    <span class="rounded px-1.5 py-0.5 font-semibold {{ $row->status === 'sent' ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300' : ($row->status === 'skipped' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300') }}">{{ $row->status }}</span>
                                    @if ($row->reason)
                                        <span class="ml-1 text-gray-400">{{ $row->reason }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-400">{{ $row->credits }}</td>
                                <td class="px-4 py-2 text-gray-500 dark:text-gray-500">{{ $row->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">{{ __('No SMS activity yet.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <x-college.modal name="sms-setup" :title="__('mNotify credentials')" :show="$showSetup" maxWidth="lg">
        <div class="space-y-4">
            <div>
                <x-input-label for="apiKey" :value="__('API key')" />
                <x-text-input wire:model="apiKey" id="apiKey" type="password" class="mt-1 block w-full" autocomplete="off" placeholder="{{ $hasKey ? __('Leave blank to keep the saved key') : '' }}" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Find it in your mNotify dashboard under API. It is stored encrypted in the database.') }}</p>
                <x-input-error :messages="$errors->get('apiKey')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="setupSenderId" :value="__('Sender ID')" />
                <x-text-input wire:model="setupSenderId" id="setupSenderId" type="text" maxlength="11" class="mt-1 block w-full" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Must be approved on your mNotify account (11 characters max).') }}</p>
                <x-input-error :messages="$errors->get('setupSenderId')" class="mt-1" />
            </div>
            <details class="text-xs text-gray-500 dark:text-gray-400">
                <summary class="cursor-pointer font-semibold">{{ __('Advanced') }}</summary>
                <div class="mt-2">
                    <x-input-label for="baseUrl" :value="__('API base URL override')" />
                    <x-text-input wire:model="baseUrl" id="baseUrl" type="url" class="mt-1 block w-full text-sm" />
                </div>
            </details>
            @if ($allowUnverifiedSave)
                <p class="rounded bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">{{ __('The key could not be verified. Saving anyway keeps it unverified until the next check.') }}</p>
            @endif
        </div>
        <x-slot name="footer">
            <x-college.button variant="secondary" wire:click="closeSetup">{{ __('Cancel') }}</x-college.button>
            @if (! $allowUnverifiedSave && $errors->has('apiKey'))
                <x-college.button variant="secondary" wire:click="$set('allowUnverifiedSave', true)">{{ __('Save anyway') }}</x-college.button>
            @endif
            <x-college.button variant="primary" wire:click="saveSetup" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="saveSetup">{{ __('Verify & save') }}</span>
                <span wire:loading wire:target="saveSetup">{{ __('Checking…') }}</span>
            </x-college.button>
        </x-slot>
    </x-college.modal>
</div>
