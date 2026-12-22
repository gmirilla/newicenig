<div class="space-y-8">
    @if ($this->selection)
        @php($selection = $this->selection)
        <x-card>
            <div class="flex items-center gap-2">
                <x-badge variant="brand">Your exam tier</x-badge>
                <h3 class="text-lg font-semibold text-slate-900 dark:text-white">{{ $selection['tier'] }}</h3>
            </div>
            <ul class="mt-4 divide-y divide-slate-200 text-sm dark:divide-white/10">
                @foreach ($selection['exams'] as $exam)
                    <li class="flex justify-between gap-4 py-2">
                        <span class="text-slate-700 dark:text-slate-300">
                            {{ $exam['name'] }}@if ($exam['code']) <span class="text-xs text-slate-500">({{ $exam['code'] }})</span>@endif
                        </span>
                        <span class="whitespace-nowrap font-medium text-slate-900 dark:text-white">{{ $selection['currency'] }} {{ number_format($exam['cost'], 2) }}</span>
                    </li>
                @endforeach
                <li class="flex justify-between py-3 text-base font-semibold text-slate-900 dark:text-white">
                    <span>Total</span>
                    <span>{{ $selection['currency'] }} {{ number_format($selection['total'], 2) }}</span>
                </li>
            </ul>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Costs are shown for information. No exam payment was taken with your application.</p>
        </x-card>
    @else
        <x-card>
            <p class="text-sm text-slate-600 dark:text-slate-400">You haven't registered for an exam tier yet.</p>
        </x-card>
    @endif

    @if ($this->otherTiers->isNotEmpty())
        <div>
            <h3 class="text-base font-semibold text-slate-900 dark:text-white">Other exam tiers</h3>
            <div class="mt-4 space-y-4">
                @foreach ($this->otherTiers as $tier)
                    <x-card>
                        <h4 class="font-semibold text-slate-900 dark:text-white">{{ $tier->name }}</h4>
                        @if ($tier->description)
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $tier->description }}</p>
                        @endif
                        <ul class="mt-3 divide-y divide-slate-200 text-sm dark:divide-white/10">
                            @foreach ($tier->activeExams as $exam)
                                <li class="flex justify-between gap-4 py-2">
                                    <span class="text-slate-700 dark:text-slate-300">{{ $exam->name }}</span>
                                    <span class="whitespace-nowrap">{{ $exam->currency }} {{ number_format($exam->cost, 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endforeach
            </div>
        </div>
    @endif
</div>
