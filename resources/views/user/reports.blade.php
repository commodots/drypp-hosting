@extends('layouts.app')
@section('title', 'Reports')
@section('content')
    @php
        $campaignCount = $campaigns->count();
        $sentCount = $campaigns->sum('sent');
        $averageOpenRate = $campaignCount ? $campaigns->avg('open_rate') : 0;
        $averageClickRate = $campaignCount ? $campaigns->avg('click_rate') : 0;
    @endphp

    <div class="mx-auto max-w-7xl space-y-6">
        <section class="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-indigo-900 p-6 text-white shadow md:p-8">
            <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-200">Email marketing</p>
                    <h1 class="mt-2 text-2xl font-bold md:text-3xl">Campaign reports</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">
                        Track engagement from your completed and currently sending campaigns.
                    </p>
                </div>
                <a href="{{ route('campaigns.create') }}"
                    class="inline-flex items-center justify-center rounded-lg bg-white px-4 py-3 text-sm font-semibold text-slate-900 hover:bg-blue-50">
                    Create campaign
                </a>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Campaign report summary">
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-slate-500">Reported campaigns</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($campaignCount) }}</p>
                <p class="mt-1 text-xs text-slate-500">Sending or completed</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-slate-500">Emails sent</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($sentCount) }}</p>
                <p class="mt-1 text-xs text-slate-500">Across reported campaigns</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-slate-500">Average open rate</p>
                <p class="mt-2 text-3xl font-bold text-blue-700">{{ number_format((float) $averageOpenRate, 1) }}%</p>
                <p class="mt-1 text-xs text-slate-500">Reported campaign average</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-slate-500">Average click rate</p>
                <p class="mt-2 text-3xl font-bold text-cyan-700">{{ number_format((float) $averageClickRate, 1) }}%</p>
                <p class="mt-1 text-xs text-slate-500">Reported campaign average</p>
            </article>
        </section>

        <section class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
            <div>
                <h2 class="text-base font-bold text-slate-900">Email reports automatically</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">Choose whether to receive campaign reports by email.</p>
            </div>
            <form action="{{ route('reports.toggle') }}" method="POST" class="m-0">
                @csrf
                <label for="auto-report-toggle" class="inline-flex cursor-pointer items-center gap-3">
                    <span class="text-sm font-semibold text-slate-700">Email reports</span>
                    <input id="auto-report-toggle" type="checkbox" name="enabled" value="1"
                        onchange="this.form.submit()" @checked(auth()->user()->auto_reports)
                        class="h-5 w-5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                </label>
            </form>
        </section>

        <section class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Campaign performance</h2>
                <p class="mt-1 text-sm text-slate-600">Open and click activity for your recent campaigns.</p>
            </div>

            @if ($campaigns->isNotEmpty())
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($campaigns as $campaign)
                        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="truncate text-base font-bold text-slate-900">{{ $campaign->name }}</h3>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Sent to {{ number_format($campaign->sent) }} recipients
                                    </p>
                                </div>
                                <a href="{{ route('reports.export', $campaign) }}"
                                    class="shrink-0 text-sm font-semibold text-blue-700 hover:text-blue-900">
                                    Export CSV
                                </a>
                            </div>

                            <div class="mt-5 grid grid-cols-2 gap-4">
                                <div class="rounded-lg bg-blue-50 p-4">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Open rate</p>
                                    <p class="mt-2 text-2xl font-bold text-blue-800">{{ $campaign->open_rate }}%</p>
                                </div>
                                <div class="rounded-lg bg-cyan-50 p-4">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-cyan-700">Click rate</p>
                                    <p class="mt-2 text-2xl font-bold text-cyan-800">{{ $campaign->click_rate }}%</p>
                                </div>
                            </div>

                            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4 text-sm">
                                <span class="text-slate-500">Estimated bounces</span>
                                <span class="font-semibold text-slate-800">{{ number_format(ceil($campaign->sent * 0.01)) }}</span>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center shadow-sm">
                    <div class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-blue-50 text-2xl text-blue-700" aria-hidden="true">▥</div>
                    <h3 class="mt-4 text-base font-bold text-slate-900">No campaign activity to report yet</h3>
                    <p class="mx-auto mt-2 max-w-lg text-sm leading-6 text-slate-600">
                        Reports will appear here after a campaign starts sending.
                    </p>
                    <a href="{{ route('campaigns.create') }}"
                        class="mt-5 inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">
                        Create a campaign
                    </a>
                </div>
            @endif
        </section>
    </div>
@endsection
