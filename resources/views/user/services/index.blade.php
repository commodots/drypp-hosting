@extends('layouts.app')
@section('title', 'My Services')
@section('content')
    <div class="max-w-7xl mx-auto space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-blue-700">DRYPP CUSTOMER PORTAL</p>
                <h1 class="text-2xl md:text-3xl font-bold text-slate-900 mt-1">My Services</h1>
                <p class="text-sm text-slate-500 mt-1">View each service purchased through your Drypp account and its fulfilment history.</p>
            </div>
            <a href="{{ route('hosting.index') }}"
                class="inline-flex justify-center rounded-lg bg-blue-700 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-800">Browse
                services</a>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            @foreach (['domain' => 'Domains', 'hosting' => 'Hosting', 'email_marketing' => 'Email marketing', 'email_delivery' => 'Email delivery'] as $type => $label)
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold text-slate-900">{{ (int) ($counts[$type] ?? 0) }}</p>
                </div>
            @endforeach
        </div>

        @if (session('status'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        <section class="space-y-4">
            <h2 class="font-semibold text-slate-900">Service inventory</h2>
            @forelse ($services as $service)
                @php
                    $order = $service->order;
                    $orderItem = $service->orderItem;
                    $payment = $order?->paymentTransactions?->first();
                    $purchaseReference = $payment?->reference ?: $order?->payment_reference;
                    $purchaseCurrency = $orderItem?->currency ?: $order?->currency;
                    $purchaseAmount = $orderItem?->line_total ?? $order?->amount;
                    $statusClasses = match ($service->status) {
                        'active' => 'bg-green-100 text-green-800',
                        'suspended', 'failed', 'cancelled' => 'bg-red-100 text-red-800',
                        default => 'bg-amber-100 text-amber-800',
                    };
                @endphp
                <article class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-4 border-b border-slate-100 p-5 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                {{ str($service->service_type)->replace('_', ' ')->toString() }}
                            </p>
                            <h3 class="mt-1 break-words text-xl font-bold text-slate-900">
                                {{ $service->service_type === 'hosting' ? ($service->hostingAccount?->domain_name ?: $service->identifier ?: $service->name) : ($service->identifier ?: $service->name) }}
                            </h3>
                        </div>
                        <span class="inline-flex w-fit shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ $statusClasses }}">
                            {{ $service->status_label }}
                        </span>
                    </div>

                    @if ($service->service_type === 'domain')
                        @php
                            $registration = $service->domainRegistration;
                            $renewals = $registration?->renewals ?? collect();
                            $domainStatus = $registration?->status ?: $service->status;
                        @endphp
                        <div class="grid gap-5 p-5 md:grid-cols-2">
                            <section>
                                <h4 class="font-semibold text-slate-900">Domain details</h4>
                                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="text-slate-500">Registration status</dt><dd class="mt-1 font-medium text-slate-800">{{ str($domainStatus)->replace('_', ' ')->title() }}</dd></div>
                                    <div><dt class="text-slate-500">Registrar</dt><dd class="mt-1 font-medium text-slate-800">{{ $service->provider ? strtoupper($service->provider) : 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Registration date</dt><dd class="mt-1 font-medium text-slate-800">{{ $registration?->registered_at?->format('d M Y') ?: $service->started_at?->format('d M Y') ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Expiry date</dt><dd class="mt-1 font-medium text-slate-800">{{ ($registration?->expires_at ?: $service->expires_at)?->format('d M Y') ?: 'Not available' }}</dd></div>
                                    <div class="sm:col-span-2">
                                        <dt class="text-slate-500">Renewal status</dt>
                                        <dd class="mt-1 font-medium text-slate-800">
                                            {{ $renewals->isNotEmpty() ? str($renewals->first()->status)->replace('_', ' ')->title() : 'No renewals yet' }}
                                        </dd>
                                    </div>
                                </dl>
                                @if ($registration?->last_error_message)
                                    <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">{{ $registration->last_error_message }}</p>
                                @endif
                                @if ($service->status === 'active' && $registration?->status === 'registered')
                                    <div class="mt-4 flex flex-wrap gap-3">
                                        <a href="{{ route('my-services.domains.show', $service) }}"
                                            class="inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Manage DNS and nameservers</a>
                                        <a href="{{ route('my-services.domains.show', $service) }}"
                                            class="inline-flex rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Renew domain</a>
                                    </div>
                                @elseif ($service->status !== 'active' && !in_array($registration?->status, ['registered', 'processing', 'queued'], true))
                                    <a href="{{ route('my-services.domain-registrant.edit', $service) }}"
                                        class="mt-4 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">
                                        {{ $registration?->status === 'unknown' ? 'Review domain registration status' : 'Submit registrant details' }}
                                    </a>
                                @endif
                            </section>

                            <section>
                                <h4 class="font-semibold text-slate-900">Service history</h4>
                                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="text-slate-500">Order number</dt><dd class="mt-1 font-medium text-slate-800">{{ $order?->order_number ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Purchase date</dt><dd class="mt-1 font-medium text-slate-800">{{ ($order?->paid_at ?: $order?->created_at)?->format('d M Y') ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Payment reference</dt><dd class="mt-1 break-all font-medium text-slate-800">{{ $purchaseReference ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Price paid</dt><dd class="mt-1 font-medium text-slate-800">{{ $purchaseCurrency ? strtoupper($purchaseCurrency).' ' : '' }}{{ $purchaseAmount !== null ? number_format((float) $purchaseAmount, 2) : 'Not available' }}</dd></div>
                                </dl>
                                <h5 class="mt-5 text-sm font-semibold text-slate-800">Renewal transactions</h5>
                                @if ($renewals->isNotEmpty())
                                    <ul class="mt-2 divide-y divide-slate-100">
                                        @foreach ($renewals as $renewal)
                                            @php
                                                $renewalOrder = $renewal->orderItem?->order;
                                                $renewalPayment = $renewalOrder?->paymentTransactions?->first();
                                                $renewalReference = $renewalPayment?->reference ?: $renewalOrder?->payment_reference;
                                                $renewalCurrency = $renewal->orderItem?->currency ?: $renewalOrder?->currency;
                                                $renewalAmount = $renewal->orderItem?->line_total ?? $renewalOrder?->amount;
                                            @endphp
                                            <li class="py-3 text-sm">
                                                <p class="font-medium text-slate-800">{{ str($renewal->status)->replace('_', ' ')->title() }} · {{ $renewal->created_at?->format('d M Y') ?: 'Date unavailable' }}</p>
                                                <p class="mt-1 text-slate-500">
                                                    Order {{ $renewalOrder?->order_number ?: 'not available' }}
                                                    @if ($renewalAmount !== null)
                                                        · {{ $renewalCurrency ? strtoupper($renewalCurrency).' ' : '' }}{{ number_format((float) $renewalAmount, 2) }}
                                                    @endif
                                                </p>
                                                @if ($renewalReference)
                                                    <p class="mt-1 break-all text-xs text-slate-500">Payment reference: {{ $renewalReference }}</p>
                                                @endif
                                                @if ($renewal->new_expires_at)
                                                    <p class="mt-1 text-xs text-slate-500">New expiry: {{ $renewal->new_expires_at->format('d M Y') }}</p>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="mt-2 text-sm text-slate-500">No renewal transactions yet.</p>
                                @endif
                            </section>
                        </div>
                    @elseif ($service->service_type === 'hosting')
                        @php
                            $account = $service->hostingAccount;
                            $usage = $account?->provider_metadata['usage'] ?? [];
                            $hostingExpiry = $account?->expires_at ?: $service->expires_at;
                        @endphp
                        <div class="grid gap-5 p-5 md:grid-cols-2">
                            <section>
                                <h4 class="font-semibold text-slate-900">Hosting details</h4>
                                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="text-slate-500">Hosting package</dt><dd class="mt-1 font-medium text-slate-800">{{ $account?->package?->name ?: $orderItem?->hostingPackage?->name ?: $service->name }}</dd></div>
                                    <div><dt class="text-slate-500">Primary domain</dt><dd class="mt-1 font-medium text-slate-800">{{ $account?->domain_name ?: $service->identifier ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Account status</dt><dd class="mt-1 font-medium text-slate-800">{{ str($account?->status ?: $service->status)->replace('_', ' ')->title() }}</dd></div>
                                    <div><dt class="text-slate-500">cPanel username</dt><dd class="mt-1 font-medium text-slate-800">{{ $account?->cpanel_username ?: 'Pending provisioning' }}</dd></div>
                                    <div><dt class="text-slate-500">Hosting server</dt><dd class="mt-1 font-medium text-slate-800">{{ $account?->server?->name ?: 'Not available' }}</dd></div>
                                    <div>
                                        <dt class="text-slate-500">Disk usage</dt>
                                        <dd class="mt-1 font-medium text-slate-800">
                                            @if (isset($usage['disk_used_mib']))
                                                {{ $usage['disk_used_mib'] }} MiB used
                                                @if (isset($usage['disk_limit_mib']))
                                                    / {{ $usage['disk_limit_mib'] === 'unlimited' ? 'Unlimited' : $usage['disk_limit_mib'].' MiB' }}
                                                @endif
                                            @else
                                                Not reported by WHM
                                            @endif
                                        </dd>
                                    </div>
                                    <div><dt class="text-slate-500">Bandwidth usage</dt><dd class="mt-1 font-medium text-slate-800">{{ data_get($usage, 'bandwidth_used_mib') !== null ? data_get($usage, 'bandwidth_used_mib').' MiB' : 'Not reported by WHM' }}</dd></div>
                                    <div><dt class="text-slate-500">Expiry date</dt><dd class="mt-1 font-medium text-slate-800">{{ $hostingExpiry?->format('d M Y') ?: 'Not set' }}</dd></div>
                                </dl>
                                @if ($account)
                                    <a href="{{ route('my-services.hosting.show', $service) }}"
                                        class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Manage Hosting</a>
                                @endif
                            </section>

                            <section>
                                <h4 class="font-semibold text-slate-900">Service history</h4>
                                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="text-slate-500">Order number</dt><dd class="mt-1 font-medium text-slate-800">{{ $order?->order_number ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Purchase date</dt><dd class="mt-1 font-medium text-slate-800">{{ ($order?->paid_at ?: $order?->created_at)?->format('d M Y') ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Payment reference</dt><dd class="mt-1 break-all font-medium text-slate-800">{{ $purchaseReference ?: 'Not available' }}</dd></div>
                                    <div><dt class="text-slate-500">Price paid</dt><dd class="mt-1 font-medium text-slate-800">{{ $purchaseCurrency ? strtoupper($purchaseCurrency).' ' : '' }}{{ $purchaseAmount !== null ? number_format((float) $purchaseAmount, 2) : 'Not available' }}</dd></div>
                                </dl>
                                <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4">
                                    <p class="text-sm font-semibold text-slate-800">Hosting renewal</p>
                                    @if ($supportEmail)
                                        @php
                                            $renewalSubject = rawurlencode('Hosting renewal request - '.($account?->domain_name ?: $service->identifier));
                                            $renewalBody = rawurlencode("Please help me renew hosting for ".($account?->domain_name ?: $service->identifier).". Order: ".($order?->order_number ?: 'not available').".");
                                        @endphp
                                        <a href="mailto:{{ $supportEmail }}?subject={{ $renewalSubject }}&body={{ $renewalBody }}"
                                            class="mt-2 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">Request renewal through support</a>
                                    @else
                                        <p class="mt-2 text-sm text-slate-600">Online hosting renewal is not available yet. Contact support before the expiry date.</p>
                                    @endif
                                </div>
                            </section>
                        </div>
                    @else
                        <div class="grid gap-5 p-5 md:grid-cols-2">
                            <section>
                                <h4 class="font-semibold text-slate-900">Service details</h4>
                                <p class="mt-2 text-sm text-slate-600">{{ $service->name }}</p>
                                @if ($service->identifier)
                                    <p class="mt-1 text-sm text-slate-600">{{ $service->identifier }}</p>
                                @endif
                            </section>
                            <section>
                                <h4 class="font-semibold text-slate-900">Service history</h4>
                                <p class="mt-2 text-sm text-slate-600">Order {{ $order?->order_number ?: 'Not available' }}</p>
                                <p class="mt-1 text-sm text-slate-600">Payment reference: {{ $purchaseReference ?: 'Not available' }}</p>
                            </section>
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-slate-200 bg-white px-5 py-12 text-center shadow-sm">
                    <p class="font-semibold text-slate-800">Your service inventory is empty</p>
                    <p class="mt-1 text-sm text-slate-500">Services will appear here after an order is paid and recorded for fulfilment.</p>
                    <a href="{{ route('hosting.index') }}"
                        class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white">Explore hosting and domains</a>
                </div>
            @endforelse
            @if ($services->count())
                <div class="rounded-xl border border-slate-200 bg-white px-5 py-4">{{ $services->links() }}</div>
            @endif
        </section>
    </div>
@endsection
