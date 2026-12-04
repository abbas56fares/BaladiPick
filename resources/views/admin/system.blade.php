@extends('layouts.app')

@section('title', 'Health')

@section('content')
<x-ui.page-header title="Health"
                  sub="Queue state, ledger consistency, and what this installation is actually running." />

<div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
    <x-ui.stat label="Failed jobs" :value="$failedJobs->count()" icon="alert"
               :tone="$failedJobs->isNotEmpty() ? 'crit' : 'good'"
               :sub="$failedJobs->isEmpty() ? 'nothing has failed' : 'newest '.\Illuminate\Support\Carbon::parse($failedJobs->first()->failed_at)->diffForHumans()" />
    <x-ui.stat label="Jobs waiting" :value="$pendingJobs" icon="clock"
               :tone="$pendingJobs > 50 ? 'warn' : 'neutral'" />
    <x-ui.stat label="Balances that do not match" :value="$driftedShops->count()" icon="coins"
               :tone="$driftedShops->isNotEmpty() ? 'crit' : 'good'"
               sub="cached balance vs its ledger" />
</div>

@if ($driftedShops->isNotEmpty())
    <x-ui.panel title="Balances that disagree with their ledger" flush>
        <ul class="divide-y divide-line">
            @foreach ($driftedShops as $shop)
                <li class="flex items-center gap-3 px-4 py-3">
                    <span class="min-w-0 flex-1">
                        <a href="{{ route('admin.accounts.ledger', $shop) }}"
                           class="block text-sm font-semibold truncate hover:text-brand">{{ $shop->shop_name }}</a>
                        <span class="block text-xs text-crit">
                            Stored balance {{ $shop->point_balance }}, ledger adds up to
                            {{ \App\Models\PointTransaction::where('shop_id', $shop->id)->sum('points') }}
                        </span>
                    </span>
                    <x-ui.button :href="route('admin.accounts.ledger', $shop)" variant="ghost" size="sm">Ledger</x-ui.button>
                </li>
            @endforeach
        </ul>
    </x-ui.panel>
@endif

<x-ui.panel title="Failed jobs" :count="$failedJobs->count().' shown'" flush>
    @if ($failedJobs->isEmpty())
        <x-ui.empty icon="check" title="No failed jobs"
                    body="A broadcast or notification that fails lands here. Until this screen existed, one failing was invisible." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Failed</th>
                        <th class="px-4 py-3 text-start">Queue</th>
                        <th class="px-4 py-3 text-start">Why</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($failedJobs as $job)
                        <tr>
                            <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">
                                {{ \Illuminate\Support\Carbon::parse($job->failed_at)->format('j M, H:i') }}
                            </td>
                            <td class="px-4 py-3 text-ink-2">{{ $job->queue }}</td>
                            <td class="px-4 py-3">
                                <span class="block max-w-[64ch] truncate font-mono text-xs">
                                    {{ \Illuminate\Support\Str::before($job->exception, "\n") }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

<x-ui.panel title="This installation">
    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            'PHP' => $phpVersion,
            'Laravel' => $laravelVersion,
            'Database' => $database,
            'Queue driver' => $queue,
            'Broadcaster' => $broadcaster,
            'Environment' => app()->environment(),
        ] as $label => $value)
            <div class="border-b border-line pb-2">
                <dt class="text-xs text-ink-3">{{ $label }}</dt>
                <dd class="font-semibold tnum">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($queue === 'sync')
        <p class="mt-4 text-sm text-ink-2">
            The queue driver is <span class="font-semibold">sync</span>, so jobs run inside the request that
            created them and nothing ever reaches the failed-jobs table. That is fine locally; a deployed
            installation should use a real queue.
        </p>
    @endif
</x-ui.panel>
@endsection
