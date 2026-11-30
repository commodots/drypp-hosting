@extends('layouts.app')
@section('title', 'Manage Hosting')
@section('content')
    @php
        $expiry = $account->expires_at ?: $service->expires_at;
    @endphp
    <div class="mx-auto max-w-5xl space-y-6">
        <div>
            <a href="{{ route('my-services.index') }}" class="text-sm font-semibold text-blue-700 hover:text-blue-900">← Back to My Services</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">Manage Hosting</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $account->domain_name }} · {{ $account->package?->name ?: $service->name }}</p>
        </div>

        @if ($errors->has('hosting'))
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">{{ $errors->first('hosting') }}</div>
        @endif
        @if ($usageError)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">{{ $usageError }}</div>
        @endif

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="font-semibold text-slate-900">Hosting account</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $account->server?->name ?: 'Server not available' }} · cPanel username:
                        {{ $account->cpanel_username ?: 'Pending provisioning' }}
                    </p>
                </div>
                <span class="inline-flex w-fit rounded-full px-3 py-1 text-xs font-semibold {{ $account->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ str($account->status)->replace('_', ' ')->title() }}
                </span>
            </div>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-slate-500">Disk usage</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        @if ($usage['diskusage'])
                            {{ $usage['diskusage']['used'] ?: 'Usage unavailable' }}
                            @if ($usage['diskusage']['limit'])
                                / {{ $usage['diskusage']['limit'] }}
                            @endif
                            @if ($usage['diskusage']['percent'] !== null)
                                · {{ number_format($usage['diskusage']['percent'], 1) }}%
                            @endif
                        @else
                            Not reported by cPanel
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500">Bandwidth usage</dt>
                    <dd class="mt-1 font-medium text-slate-800">
                        @if ($usage['bandwidthusage'])
                            {{ $usage['bandwidthusage']['used'] ?: 'Usage unavailable' }}
                            @if ($usage['bandwidthusage']['limit'])
                                / {{ $usage['bandwidthusage']['limit'] }}
                            @endif
                            @if ($usage['bandwidthusage']['percent'] !== null)
                                · {{ number_format($usage['bandwidthusage']['percent'], 1) }}%
                            @endif
                        @else
                            Not reported by cPanel
                        @endif
                    </dd>
                </div>
                <div><dt class="text-slate-500">Expiry date</dt><dd class="mt-1 font-medium text-slate-800">{{ $expiry?->format('d M Y') ?: 'Not set' }}</dd></div>
            </dl>
            @unless ($cpanelReady)
                <p class="mt-5 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">cPanel access is unavailable until this account is active and its secure cPanel hostname is configured.</p>
            @endunless
        </section>

        <section class="space-y-3">
            <div>
                <h2 class="font-semibold text-slate-900">cPanel tools</h2>
                <p class="mt-1 text-sm text-slate-500">Each tool opens a short-lived cPanel single sign-on session. Provider permissions and your hosting plan determine which functions are available.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($features as $key => $feature)
                    <article class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div>
                            <h3 class="font-semibold text-slate-900">{{ $feature['title'] }}</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ $feature['description'] }}</p>
                        </div>
                        @if ($cpanelReady)
                            <form method="POST" action="{{ route('my-services.hosting.sso', ['service' => $service, 'feature' => $key]) }}">
                                @csrf
                                <button type="submit" class="inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">
                                    Open in cPanel
                                </button>
                            </form>
                        @else
                            <button type="button" disabled class="inline-flex w-fit cursor-not-allowed rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-500">
                                Unavailable
                            </button>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-slate-900">Hosting renewal</h2>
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
