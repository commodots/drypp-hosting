@extends('layouts.app')
@section('title', 'Manage Hosting')
@section('content')
    @php
        $usage = $account->provider_metadata['usage'] ?? [];
        $expiry = $account->expires_at ?: $service->expires_at;
    @endphp
    <div class="mx-auto max-w-4xl space-y-6">
        <div>
            <a href="{{ route('my-services.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">← Back to My Services</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">Manage Hosting</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $account->domain_name }}</p>
        </div>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-slate-900">Account details</h2>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Package</dt><dd class="mt-1 font-medium text-slate-800">{{ $account->package?->name ?: $service->name }}</dd></div>
                <div><dt class="text-slate-500">Status</dt><dd class="mt-1 font-medium text-slate-800">{{ str($account->status)->replace('_', ' ')->title() }}</dd></div>
                <div><dt class="text-slate-500">cPanel username</dt><dd class="mt-1 font-medium text-slate-800">{{ $account->cpanel_username ?: 'Pending provisioning' }}</dd></div>
                <div><dt class="text-slate-500">Server</dt><dd class="mt-1 font-medium text-slate-800">{{ $account->server?->name ?: 'Not available' }}</dd></div>
                <div><dt class="text-slate-500">Disk usage</dt><dd class="mt-1 font-medium text-slate-800">{{ isset($usage['disk_used_mib']) ? $usage['disk_used_mib'].' MiB used' : 'Not reported by WHM' }}</dd></div>
                <div><dt class="text-slate-500">Bandwidth usage</dt><dd class="mt-1 font-medium text-slate-800">{{ data_get($usage, 'bandwidth_used_mib') !== null ? data_get($usage, 'bandwidth_used_mib').' MiB' : 'Not reported by WHM' }}</dd></div>
                <div><dt class="text-slate-500">Expiry date</dt><dd class="mt-1 font-medium text-slate-800">{{ $expiry?->format('d M Y') ?: 'Not set' }}</dd></div>
            </dl>
            @if ($account->status === 'active' && $cpanelUrl)
                <a href="{{ $cpanelUrl }}" target="_blank" rel="noopener noreferrer"
                    class="mt-5 inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Open cPanel</a>
            @elseif ($account->status !== 'active')
                <p class="mt-5 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">cPanel access will be available after the hosting account is active.</p>
            @else
                <p class="mt-5 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">The cPanel address is not available. Contact support for assistance.</p>
            @endif
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-slate-900">Renewal</h2>
            @if ($supportEmail)
                @php
                    $renewalSubject = rawurlencode('Hosting renewal request - '.$account->domain_name);
                    $renewalBody = rawurlencode('Please help me renew hosting for '.$account->domain_name.'.');
                @endphp
                <a href="mailto:{{ $supportEmail }}?subject={{ $renewalSubject }}&body={{ $renewalBody }}"
                    class="mt-2 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">Request renewal through support</a>
            @else
                <p class="mt-2 text-sm text-slate-600">Online hosting renewal is not available yet. Contact support before the expiry date.</p>
            @endif
        </section>
    </div>
@endsection
