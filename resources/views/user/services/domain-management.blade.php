@extends('layouts.app')
@section('title', 'Manage ' . $service->identifier)
@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-sm font-semibold text-blue-700">DOMAIN MANAGEMENT</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $service->identifier }}</h1>
            <p class="mt-2 text-sm text-slate-600">
                Registered
                @if($registration->registered_at) {{ $registration->registered_at->format('d M Y') }} @endif
                @if($registration->expires_at) · Expires {{ $registration->expires_at->format('d M Y') }} @endif
            </p>
        </div>
        <a href="{{ route('my-services.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Back to My Services</a>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-green-300 bg-green-50 p-4 text-sm text-green-800" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Renew this domain</h2>
                <p class="mt-1 text-sm text-slate-600">Renewal is charged through Paystack. Porkbun is asked to renew only after Paystack verifies your payment.</p>
            </div>
            @if($renewalQuote)
                <form method="GET" action="{{ route('my-services.domains.show', $service) }}" class="flex items-center gap-2">
                    <label class="sr-only" for="renewal-currency">Renewal currency</label>
                    <select id="renewal-currency" name="currency" class="rounded-lg border-slate-300 text-sm">
                        @foreach($currencyChoices as $choice)
                            <option value="{{ $choice }}" @selected($currency === $choice)>{{ $choice }}</option>
                        @endforeach
                    </select>
                    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Update quote</button>
                </form>
            @endif
        </div>

        @if($renewalError)
            <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $renewalError }}</p>
        @elseif($renewalQuote)
            @if(!$renewalQuote['renewal_available'])
                <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                    Porkbun will allow another renewal after {{ $renewalQuote['renewal_available_at']->format('d M Y') }}.
                </p>
            @endif
            <div class="mt-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span class="text-2xl font-bold text-slate-900">{{ $currency }} {{ number_format($renewalQuote['selling_price'], 2) }}</span>
                <span class="text-sm text-slate-500">for the registrar's minimum renewal term</span>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                Price checked with Porkbun. The final amount is rechecked before Paystack checkout.
                @if($currency === 'NGN') NGN display conversion rate: {{ number_format((float) $renewalQuote['exchange_rate'], 2) }} per USD. @endif
            </p>
            @if($renewalQuote['renewal_available'])
                <form method="POST" action="{{ route('my-services.domains.renew', $service) }}" class="mt-5 max-w-2xl space-y-4">
                    @csrf
                    <input type="hidden" name="currency" value="{{ $currency }}">
                    <label class="flex items-start gap-3 text-sm text-slate-600">
                        <input type="checkbox" name="consent" value="1" required class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                        <span>I authorize Drypp to charge {{ $currency }} {{ number_format($renewalQuote['selling_price'], 2) }} through Paystack for this one-time renewal. I understand the registrar's applicable renewal terms apply; this does not change any separate auto-renew setting on the registrar account.</span>
                    </label>
                    <button class="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Review renewal order</button>
                </form>
            @endif
        @endif
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Nameservers</h2>
        @if($nameserversError)
            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $nameserversError }}</p>
        @else
            <form method="POST" action="{{ route('my-services.domains.nameservers.update', $service) }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <div class="grid gap-3 sm:grid-cols-2">
                    @for($index = 0; $index < max(2, min(4, count($nameservers))); $index++)
                        <label class="block text-sm font-medium text-slate-700">
                            Nameserver {{ $index + 1 }}
                            <input name="nameservers[]" type="text" value="{{ old('nameservers.'.$index, $nameservers[$index] ?? '') }}"
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-blue-600 focus:ring-blue-600">
                        </label>
                    @endfor
                </div>
                <label class="flex items-start gap-3 text-sm text-slate-600">
                    <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                    <span>I confirm that changing nameservers can affect website, email, and other DNS services.</span>
                </label>
                <button class="rounded-lg border border-blue-700 px-4 py-2.5 text-sm font-semibold text-blue-800">Save nameservers</button>
            </form>
        @endif
        @if($nameservers)
            <p class="mt-3 text-xs text-slate-500">Current: {{ implode(', ', $nameservers) }}</p>
        @endif
    </section>

    <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">DNS records</h2>
            <p class="mt-1 text-sm text-slate-600">Changes affect live DNS. Propagation time depends on the record TTL and resolver caches.</p>
        </div>

        @if($recordsError)
            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $recordsError }}</p>
        @else
            @forelse($records as $record)
                <div class="rounded-lg border border-slate-200 p-4">
                    <form method="POST" action="{{ route('my-services.domains.dns.update', ['service' => $service, 'recordId' => $record['id'] ?? '']) }}" class="grid gap-3 md:grid-cols-6">
                        @csrf
                        <label class="text-sm font-medium text-slate-700 md:col-span-1">Name
                            <input name="name" value="{{ $record['name'] ?? '' }}" placeholder="@ (root)" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700 md:col-span-1">Type
                            <input name="type" value="{{ $record['type'] ?? '' }}" readonly class="mt-1 w-full rounded-lg border-slate-300 bg-slate-50 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700 md:col-span-2">Value
                            <input name="content" value="{{ $record['content'] ?? '' }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">TTL
                            <input name="ttl" type="number" min="0" max="86400" value="{{ $record['ttl'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">Priority
                            <input name="prio" type="number" min="0" max="65535" value="{{ $record['prio'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <input type="hidden" name="notes" value="{{ $record['notes'] ?? '' }}">
                        <div class="flex flex-wrap items-center gap-3 md:col-span-6">
                            <label class="flex items-start gap-2 text-xs text-slate-600">
                                <input type="checkbox" name="confirm" value="1" required class="mt-0.5 rounded border-slate-300">
                                Confirm this live DNS change
                            </label>
                            <button class="rounded-lg bg-blue-700 px-3 py-2 text-sm font-semibold text-white">Save record</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('my-services.domains.dns.delete', ['service' => $service, 'recordId' => $record['id'] ?? '']) }}" class="mt-3">
                        @csrf
                        @method('DELETE')
                        <label class="inline-flex items-start gap-2 text-xs text-red-700">
                            <input type="checkbox" name="confirm" value="1" required class="mt-0.5 rounded border-red-300">
                            Confirm removal of this record
                        </label>
                        <button class="ml-3 text-sm font-semibold text-red-700 hover:text-red-900">Delete record</button>
                    </form>
                </div>
            @empty
                <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">No editable DNS records were returned for this domain.</p>
            @endforelse

            <div class="rounded-lg border border-blue-100 bg-blue-50/40 p-4">
                <h3 class="font-semibold text-slate-900">Add a DNS record</h3>
                <form method="POST" action="{{ route('my-services.domains.dns.store', $service) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    @csrf
                    <label class="text-sm font-medium text-slate-700">Name (blank for root)
                        <input name="name" value="{{ old('name') }}" placeholder="www" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium text-slate-700">Type
                        <select name="type" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach(['A', 'AAAA', 'CNAME', 'ALIAS', 'MX', 'TXT', 'SRV', 'CAA'] as $type)
                                <option value="{{ $type }}" @selected(old('type') === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Value
                        <input name="content" value="{{ old('content') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium text-slate-700">TTL (seconds)
                        <input name="ttl" type="number" min="0" max="86400" value="{{ old('ttl', 600) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium text-slate-700">Priority (MX/SRV)
                        <input name="prio" type="number" min="0" max="65535" value="{{ old('prio') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Notes (optional)
                        <input name="notes" value="{{ old('notes') }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="flex items-start gap-2 pt-6 text-xs text-slate-600">
                        <input type="checkbox" name="confirm" value="1" required class="mt-0.5 rounded border-slate-300">
                        Confirm live DNS change
                    </label>
                    <div class="sm:col-span-2 lg:col-span-5">
                        <button class="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white">Create DNS record</button>
                    </div>
                </form>
            </div>
        @endif
    </section>
</div>
@endsection
