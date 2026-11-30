@extends('layouts.app')
@section('title', 'Domain Management')
@section('content')
<div class="admin-page-heading">
    <div><h1>Domain Management</h1><p>Review domain services created from paid and legacy orders.</p></div>
    <a class="admin-button" href="{{ route('admin.domain-pricing.index') }}">Domain pricing</a>
</div>
<section class="admin-panel">
    <h2>Customer domain services</h2>
    <form method="GET" action="{{ route('admin.domains.index') }}" class="flex flex-wrap gap-2 mb-4">
        <label class="sr-only" for="domain-search">Search domain, customer, or order reference</label>
        <input id="domain-search" type="search" name="q" value="{{ $search }}" placeholder="Domain, email, order or payment reference"
            class="rounded-lg border border-slate-300 px-3 py-2">
        <button class="admin-button admin-button-primary" type="submit">Search</button>
        @if($search !== '')<a class="admin-button" href="{{ route('admin.domains.index') }}">Clear</a>@endif
    </form>
    @if($domains->isEmpty())
        <div class="admin-empty">No domain services have been recorded. Domain registrar provisioning is not yet available.</div>
    @else
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Domain</th><th>Customer</th><th>Provider</th><th>Order</th><th>Service / registration</th><th>Expires</th><th>Action</th></tr></thead>
            <tbody>@foreach($domains as $domain)
                <tr>
                    <td><strong>{{ $domain->identifier ?: $domain->name }}</strong></td>
                    <td>{{ $domain->user?->name }}<br><span>{{ $domain->user?->email }}</span></td>
                    <td>{{ $domain->provider ?: 'Not assigned' }}</td>
                    <td>{{ $domain->order?->order_number ?: 'Legacy record' }}</td>
                    <td><span class="admin-status" data-state="{{ str_contains($domain->status, 'failed') ? 'failed' : ($domain->status === 'active' ? 'active' : 'pending') }}">{{ str_replace('_', ' ', ucfirst($domain->status)) }}</span>
                        @if($domain->domainRegistration)<br><span>Registrar: {{ ucfirst($domain->domainRegistration->status) }}</span>@endif
                        @if($domain->domainRegistration?->last_error_code)<br><span>{{ $domain->domainRegistration->last_error_code }}</span>@endif
                    </td>
                    <td>{{ $domain->domainRegistration?->expires_at?->format('M j, Y') ?: ($domain->expires_at?->format('M j, Y') ?: 'Not recorded') }}
                        @if($domain->domainRegistration?->renewals?->isNotEmpty())
                            <br><span>{{ $domain->domainRegistration->renewals->count() }} renewal record(s)</span>
                        @endif
                    </td>
                    <td>
                        @if($domain->domainRegistration && in_array($domain->domainRegistration->status, ['unknown', 'registration_failed', 'registered'], true))
                            <form method="POST" action="{{ route('admin.domains.reconcile', $domain->domainRegistration) }}"
                                onsubmit="return confirm('Reconcile this domain with Porkbun? This will not submit a new registration.')">
                                @csrf<button class="admin-button" type="submit">Reconcile</button>
                            </form>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach</tbody>
        </table></div>
        <div style="margin-top:16px">{{ $domains->links() }}</div>
    @endif
</section>
<section class="admin-panel">
    <h2>Registrar registration records</h2>
    @if($registrations->isEmpty())
        <div class="admin-empty">No domain registration records found.</div>
    @else
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Domain</th><th>Customer</th><th>Order</th><th>Registrar status</th><th>Registered / expiry</th><th>Last issue / action</th></tr></thead>
            <tbody>@foreach($registrations as $registration)
                <tr>
                    <td><strong>{{ $registration->orderItem?->domain_name ?: 'Domain unavailable' }}</strong><br><span>Registrar ID: {{ $registration->registrar_order_id ?: '—' }}</span></td>
                    <td>{{ $registration->user?->name }}<br><span>{{ $registration->user?->email }}</span></td>
                    <td>
                        @if($registration->orderItem?->order)
                            <a class="underline" href="{{ route('admin.orders.show', $registration->orderItem->order) }}">{{ $registration->orderItem->order->order_number }}</a>
                            <br><span>{{ $registration->orderItem->order->payment_reference ?: 'No payment reference' }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ str_replace('_', ' ', ucfirst($registration->status)) }}</td>
                    <td>{{ $registration->registered_at?->format('M j, Y') ?: '—' }}<br><span>{{ $registration->expires_at?->format('M j, Y') ?: 'Expiry unknown' }}</span></td>
                    <td>
                        @if($registration->last_error_code)<span>{{ $registration->last_error_code }}</span><br>@endif
                        @if(in_array($registration->status, ['unknown', 'registration_failed', 'registered'], true))
                            <form method="POST" action="{{ route('admin.domains.reconcile', $registration) }}"
                                onsubmit="return confirm('Check registrar state only? This does not submit a registration.')">
                                @csrf<button class="admin-button" type="submit">Reconcile</button>
                            </form>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach</tbody>
        </table></div>
        <div style="margin-top:16px">{{ $registrations->links() }}</div>
    @endif
</section>
<div class="admin-alert admin-alert-info" role="note">Domain reconciliation checks registrar account state only and never submits a new registration. Renewal history is attached to each domain record.</div>
@endsection
