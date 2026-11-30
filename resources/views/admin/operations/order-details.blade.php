@extends('layouts.app')
@section('title', 'Order '.$order->order_number)
@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Order {{ $order->order_number }}</h1>
            <p>{{ $order->user?->name }} · {{ $order->user?->email }} · Created {{ $order->created_at?->format('M j, Y H:i') }}</p>
        </div>
        <a class="admin-button" href="{{ route('admin.orders.index') }}">All orders</a>
    </div>

    <div class="admin-grid">
        <section class="admin-panel">
            <h2>Order and payment status</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-slate-500">Order status</dt><dd class="font-semibold">{{ str_replace('_', ' ', ucfirst($order->status)) }}</dd></div>
                <div><dt class="text-slate-500">Paid at</dt><dd class="font-semibold">{{ $order->paid_at?->format('M j, Y H:i') ?: 'Not recorded' }}</dd></div>
                <div><dt class="text-slate-500">Amount</dt><dd class="font-semibold">{{ $order->formattedAmount() }}</dd></div>
                <div><dt class="text-slate-500">Payment reference</dt><dd class="font-semibold break-all">{{ $order->payment_reference ?: '—' }}</dd></div>
            </dl>
        </section>
        <section class="admin-panel">
            <h2>Payment transactions</h2>
            @forelse($order->paymentTransactions as $transaction)
                <div class="border-b border-slate-100 py-2 last:border-0">
                    <strong>{{ $transaction->reference }}</strong>
                    <div class="text-sm">{{ strtoupper($transaction->currency) }} {{ number_format($transaction->amount_minor / 100, 2) }}
                        · {{ str_replace('_', ' ', ucfirst($transaction->status)) }}
                        · Verified {{ $transaction->verified_at?->format('M j, Y H:i') ?: 'not verified' }}</div>
                </div>
            @empty
                <p class="text-sm text-slate-500">No transaction record is linked to this order.</p>
            @endforelse
        </section>
    </div>

    <section class="admin-panel">
        <h2>Order items</h2>
        @forelse($order->items as $item)
            <article class="border-b border-slate-100 py-4 last:border-0">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-semibold">{{ $item->domain_name ?: $item->hostingPackage?->name ?: str_replace('_', ' ', ucfirst($item->item_type)) }}</h3>
                        <p class="text-sm text-slate-600">{{ str_replace('_', ' ', ucfirst($item->item_type)) }}
                            · {{ $item->quantity }} × {{ strtoupper($item->currency) }} {{ number_format((float) $item->unit_price, 2) }}
                            · Fulfilment: {{ str_replace('_', ' ', ucfirst($item->fulfillment_status)) }}</p>
                        @if($item->billing_period)<p class="text-sm text-slate-600">Billing period: {{ $item->billing_period }}</p>@endif
                        @if($item->domainRegistration)
                            <p class="text-sm text-slate-600">Registrar: {{ ucfirst($item->domainRegistration->status) }}
                                · Registered {{ $item->domainRegistration->registered_at?->format('M j, Y') ?: 'not recorded' }}
                                · Expires {{ $item->domainRegistration->expires_at?->format('M j, Y') ?: 'not recorded' }}</p>
                            @if($item->domainRegistration->last_error_code)
                                <p class="text-sm text-amber-700">{{ $item->domainRegistration->last_error_code }}: {{ $item->domainRegistration->last_error_message }}</p>
                            @endif
                        @endif
                        @if($item->domainRenewal)
                            <p class="text-sm text-slate-600">Renewal: {{ ucfirst($item->domainRenewal->status) }}
                                · {{ $item->domainRenewal->old_expires_at?->format('M j, Y') ?: '—' }}
                                → {{ $item->domainRenewal->new_expires_at?->format('M j, Y') ?: 'pending' }}</p>
                        @endif
                    </div>
                    <strong>{{ strtoupper($item->currency) }} {{ number_format((float) $item->line_total, 2) }}</strong>
                </div>
            </article>
        @empty
            <p class="text-sm text-slate-500">This legacy order has no itemized snapshot.</p>
        @endforelse
    </section>

    <section class="admin-panel">
        <h2>Individual service fulfilment</h2>
        @forelse($services as $service)
            <div class="border-b border-slate-100 py-3 last:border-0">
                <strong>{{ $service->name }}</strong> · {{ $service->identifier ?: 'No identifier' }}
                <span class="admin-status" data-state="{{ str_contains($service->status, 'failed') ? 'failed' : ($service->status === 'active' ? 'active' : 'pending') }}">{{ str_replace('_', ' ', ucfirst($service->status)) }}</span>
                <div class="text-sm text-slate-600">
                    {{ ucfirst($service->service_type) }} · {{ $service->provider ?: 'Provider not assigned' }}
                    · Expires {{ $service->expires_at?->format('M j, Y') ?: 'not recorded' }}
                    @if($service->hostingAccount)
                        · cPanel {{ $service->hostingAccount->cpanel_username ?: '—' }}
                        · WHM ID {{ $service->hostingAccount->external_account_id ?: '—' }}
                    @endif
                </div>
            </div>
        @empty
            <p class="text-sm text-slate-500">No individual service records exist for this order.</p>
        @endforelse
    </section>

    <div class="admin-grid">
        <section class="admin-panel">
            <h2>Internal support notes</h2>
            @forelse($notes as $note)
                <div class="border-b border-slate-100 py-2 last:border-0">
                    <p class="whitespace-pre-wrap">{{ $note->body }}</p>
                    <small class="text-slate-500">{{ $note->admin?->name ?: 'Former admin' }} · {{ $note->created_at->format('M j, Y H:i') }}</small>
                </div>
            @empty
                <p class="text-sm text-slate-500">No notes recorded.</p>
            @endforelse
            <form method="POST" action="{{ route('admin.orders.notes.store', $order) }}" class="mt-4 space-y-2">
                @csrf
                <label for="support-note" class="block text-sm font-medium">Add internal note</label>
                <textarea id="support-note" name="body" rows="3" maxlength="5000" required class="w-full rounded-lg border border-slate-300 p-3"></textarea>
                <button class="admin-button admin-button-primary" type="submit">Save note</button>
            </form>
        </section>
        <section class="admin-panel">
            <h2>Refund requests</h2>
            @forelse($refundRequests as $refund)
                <div class="border-b border-slate-100 py-2 last:border-0">
                    <strong>{{ strtoupper($refund->currency) }} {{ number_format($refund->amount_minor / 100, 2) }} · {{ ucfirst($refund->status) }}</strong>
                    <p class="text-sm">{{ $refund->reason }}</p>
                    @if($refund->resolution_note)<p class="text-sm">{{ $refund->resolution_note }}</p>@endif
                    @if($refund->provider_reference)<p class="text-sm">Provider reference: {{ $refund->provider_reference }}</p>@endif
                    <small class="text-slate-500">Requested by {{ $refund->requester?->name ?: 'Former admin' }} · {{ $refund->created_at->format('M j, Y H:i') }}</small>
                </div>
            @empty
                <p class="text-sm text-slate-500">No refund requests recorded.</p>
            @endforelse
            @if($order->paid_at || $order->paymentTransactions->contains(fn ($transaction) => $transaction->verified_at))
                <form method="POST" action="{{ route('admin.orders.refunds.store', $order) }}" class="mt-4 space-y-2">
                    @csrf
                    <label class="block text-sm font-medium" for="refund-amount">Amount ({{ strtoupper($order->currency ?: 'NGN') }})</label>
                    <input id="refund-amount" type="number" name="amount" min="0.01" step="0.01" max="{{ $order->amount ?? $order->amount_ngn }}" class="w-full rounded-lg border border-slate-300 p-2" placeholder="Leave blank for full amount">
                    <label class="block text-sm font-medium" for="refund-reason">Reason</label>
                    <textarea id="refund-reason" name="reason" rows="3" maxlength="2000" required class="w-full rounded-lg border border-slate-300 p-3"></textarea>
                    <button class="admin-button" type="submit">Record refund request</button>
                    <p class="text-xs text-amber-700">This records a request only; process any approved refund in Paystack separately.</p>
                </form>
            @endif
        </section>
    </div>

    <section class="admin-panel">
        <h2>Related support tickets</h2>
        @forelse($tickets as $ticket)
            <p><a class="underline" href="{{ route('admin.support.index') }}">Ticket #{{ $ticket->id }}: {{ $ticket->subject }}</a> · {{ ucfirst(str_replace('_', ' ', $ticket->status)) }}</p>
        @empty
            <p class="text-sm text-slate-500">No support tickets linked to this order.</p>
        @endforelse
    </section>
@endsection
