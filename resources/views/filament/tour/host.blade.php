@php
    $user = auth()->user();
    $registry = new \App\Support\Tours\TourRegistry($user);
    $config = [
        'tours' => $registry->all(),
        'autostart' => ! $user->hasSeenTour('welcome'),
        'stateUrl' => route('filament.admin.tours.state', ['tour' => '__TOUR__']),
    ];
@endphp

<div x-data="lexTour(@js($config))" x-on:keydown.window="onKey($event)" data-lex-tour-ui>
    {{-- First-login invitation --}}
    <div x-cloak x-show="prompt" x-transition.opacity
         class="fixed bottom-4 right-4 z-[70] w-[min(360px,calc(100vw-32px))] rounded-xl bg-white p-4 shadow-xl ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10"
         role="dialog" aria-labelledby="lex-tour-prompt-title">
        <div class="flex items-start gap-3">
            <x-filament::icon icon="heroicon-o-map" class="mt-0.5 h-6 w-6 shrink-0 text-primary-600 dark:text-primary-400" />
            <div class="min-w-0">
                <p id="lex-tour-prompt-title" class="text-sm font-semibold text-gray-950 dark:text-white">New here? Take a quick tour</p>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                    A short walkthrough of the screens you'll use as
                    <strong>{{ \App\Support\Tours\TourRegistry::personaLabel($registry->persona()) }}</strong>.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-filament::button size="sm" x-on:click="start('welcome')">Start tour</x-filament::button>
                    <x-filament::button size="sm" color="gray" x-on:click="later()">Later</x-filament::button>
                    <x-filament::link size="sm" color="gray" tag="button" x-on:click="never()">Don't show again</x-filament::link>
                </div>
            </div>
        </div>
    </div>

    {{-- Active tour --}}
    <template x-if="tour">
        <div class="fixed inset-0 z-[60]" aria-live="polite">
            {{-- Click-blocker + dimmer (dimming moves to the spotlight's shadow when there is a target) --}}
            <div class="absolute inset-0" :class="rect ? 'bg-transparent' : 'bg-gray-950/50'"></div>

            <div class="pointer-events-none absolute rounded-lg ring-2 ring-primary-500 transition-all duration-200"
                 :style="spotStyle()"></div>

            <div data-lex-tour-card tabindex="-1" role="dialog" aria-modal="true" :aria-label="step ? step.title : 'Guided tour'"
                 class="absolute rounded-xl bg-white p-5 shadow-2xl ring-1 ring-gray-950/10 outline-none transition-[top,left] duration-200 dark:bg-gray-900 dark:ring-white/10"
                 :style="cardStyle()" x-show="! busy">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400"
                       x-text="tour.title + ' · ' + (index + 1) + ' / ' + total"></p>
                    <button type="button" x-on:click="skip()" class="-m-1 rounded p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Close tour">
                        <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <h2 class="mt-1 text-base font-semibold text-gray-950 dark:text-white" x-text="step.title"></h2>
                <div class="mt-2 space-y-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300 [&_kbd]:rounded [&_kbd]:border [&_kbd]:border-gray-300 [&_kbd]:px-1 [&_kbd]:text-xs dark:[&_kbd]:border-gray-600"
                     x-html="step.body"></div>

                {{-- progress --}}
                <div class="mt-4 h-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" aria-hidden="true">
                    <div class="h-1 bg-primary-500 transition-all" :style="`width:${((index + 1) / total) * 100}%`"></div>
                </div>

                <div class="mt-4 flex items-center justify-between gap-2">
                    <button type="button" x-on:click="skip()" class="text-sm font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                        Skip tour
                    </button>
                    <div class="flex gap-2">
                        <x-filament::button size="sm" color="gray" x-on:click="back()" x-bind:disabled="index === 0">Back</x-filament::button>
                        <x-filament::button size="sm" x-on:click="next()">
                            <span x-text="isLast ? 'Finish' : 'Next'"></span>
                        </x-filament::button>
                    </div>
                </div>
            </div>

            {{-- shown while navigating / waiting for the page --}}
            <div x-show="busy" class="absolute bottom-6 left-1/2 -translate-x-1/2 rounded-full bg-white px-4 py-2 text-sm text-gray-600 shadow-lg dark:bg-gray-900 dark:text-gray-300">
                Loading next step…
            </div>
        </div>
    </template>
</div>
