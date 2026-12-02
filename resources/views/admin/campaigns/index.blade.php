@extends('layouts.app')
@section('title', 'Campaign Control Room')
@section('content')
    <div class="space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Campaign control room</h1>
                <p>Monitor campaign progress and manage delivery routes.</p>
            </div>
        </div>

        <nav aria-label="Campaign status filters" class="flex flex-wrap gap-2">
            @foreach (['queued' => 'Queued', 'sending' => 'Sending', 'paused' => 'Paused', 'completed' => 'Completed', 'failed' => 'Failed'] as $key => $label)
                <a href="{{ route('admin.campaigns.index', ['status' => $key]) }}"
                    class="admin-button {{ $status === $key ? 'admin-button-primary' : '' }}">
                    {{ $label }}
                    <span class="ml-2 rounded-full bg-white/20 px-2 py-0.5 text-[10px]">
                        {{ \App\Models\Campaign::where('status', $key)->count() }}
                    </span>
                </a>
            @endforeach
        </nav>

        <section class="admin-panel !p-0">
            <div class="admin-table-wrap !border-0 !rounded-none">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Campaign / Owner</th>
                            <th>Progress</th>
                            <th>Server Route</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($campaigns as $campaign)
                            @php
                                $percent = $campaign->total_emails > 0
                                    ? ($campaign->sent / $campaign->total_emails) * 100
                                    : 0;
                                $isFinished = $campaign->sent >= $campaign->total_emails && $campaign->total_emails > 0;
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $campaign->name }}</strong>
                                    <div class="mt-1 text-xs text-slate-500">{{ $campaign->user->name }}</div>
                                    <span class="admin-status mt-2"
                                        data-state="{{ $campaign->status === 'failed' ? 'failed' : ($campaign->status === 'completed' ? 'active' : 'pending') }}">
                                        {{ $campaign->status }}
                                    </span>
                                </td>
                                <td>
                                    <div class="mb-1 flex justify-between gap-3 text-xs font-semibold text-slate-600">
                                        <span>{{ number_format($campaign->sent) }} / {{ number_format($campaign->total_emails) }}</span>
                                        <span>{{ round($percent) }}%</span>
                                    </div>
                                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                                        <div class="h-full rounded-full transition-all duration-700 {{ $isFinished ? 'bg-emerald-500' : 'bg-blue-600' }}"
                                            style="width: {{ $percent }}%"></div>
                                    </div>
                                    @if ($isFinished)
                                        <div class="mt-1 text-right text-[10px] font-bold text-emerald-700">Completed</div>
                                    @endif
                                </td>
                                <td>
                                    @if (in_array($campaign->status, ['queued', 'sending', 'paused']))
                                        <form action="{{ route('admin.campaigns.assign', $campaign) }}" method="POST"
                                            class="flex min-w-56 gap-2">
                                            @csrf
                                            <select name="smtp_id" class="min-w-0 flex-1 rounded-lg border-slate-300 bg-slate-50 text-xs focus:border-blue-500 focus:ring-blue-500">
                                                <option value="">-- Assign Server --</option>
                                                @foreach ($smtps as $smtp)
                                                    <option value="{{ $smtp->id }}" {{ $campaign->smtp_id == $smtp->id ? 'selected' : '' }}>
                                                        {{ $smtp->name }} (Lim: {{ $smtp->daily_limit }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            <button class="admin-button admin-button-primary">
                                                {{ $campaign->status === 'queued' ? 'Launch' : 'Switch' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs font-semibold text-slate-500">Routed via:</span>
                                        <div class="text-sm text-slate-700">{{ $campaign->smtp->name ?? 'N/A' }}</div>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if (in_array($campaign->status, ['sending', 'paused']))
                                        <a href="{{ route('admin.campaigns.toggle', $campaign) }}"
                                            class="admin-button {{ $campaign->status === 'paused' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'admin-button-danger' }}">
                                            {{ $campaign->status === 'paused' ? 'Resume' : 'Pause' }}
                                        </a>
                                    @else
                                        <span class="text-xs italic text-slate-400">No actions</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <div class="admin-empty">No campaigns found in '{{ ucfirst($status) }}'.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
