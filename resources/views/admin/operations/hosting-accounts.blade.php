@extends('layouts.app')
@section('title', 'Hosting Accounts')
@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Hosting Accounts</h1>
            <p>Customer accounts, package assignments, provider references and lifecycle status.</p>
        </div>
        <a class="admin-button admin-button-primary" href="{{ route('admin.provisioning.index') }}">Provisioning queue</a>
    </div>
    <section class="admin-panel">
        <h2>All hosting accounts</h2>
        <form method="GET" action="{{ route('admin.hosting.accounts') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="hosting-search">Search account, customer, or order</label>
            <input id="hosting-search" type="search" name="q" value="{{ $search }}" placeholder="Domain, username, email, WHM ID or order"
                class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
            @if($search !== '')<a class="admin-button" href="{{ route('admin.hosting.accounts') }}">Clear</a>@endif
        </form>
        @if ($accounts->isEmpty())
            <div class="admin-empty">No hosting accounts have been created yet.</div>
        @else
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Domain / account</th>
                            <th>Customer</th>
                            <th>Package</th>
                            <th>Server</th>
                            <th>Order</th>
                            <th>Status</th>
                            <th>Activated / expires</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td><strong>{{ $account->domain_name }}</strong>
                                    @if ($account->cpanel_username)
                                        <br><span>cPanel: {{ $account->cpanel_username }}</span>
                                    @endif
                                    <br><span>WHM ID: {{ $account->external_account_id ?: '—' }}</span>
                                </td>
                                <td>{{ $account->user?->name }}<br><span>{{ $account->user?->email }}</span></td>
                                <td>{{ $account->package?->name ?: '—' }}</td>
                                <td>{{ $account->server?->name ?: 'Unassigned' }}</td>
                                <td>{{ $account->order?->order_number ?: '—' }}</td>
                                <td><span class="admin-status"
                                        data-state="{{ str_contains($account->status, 'failed') || $account->status === 'suspended' ? 'failed' : ($account->status === 'active' ? 'active' : 'pending') }}">{{ str_replace('_', ' ', ucfirst($account->status)) }}</span>
                                </td>
                                <td>{{ $account->activated_at?->format('M j, Y') ?: 'Not recorded' }}
                                    <br><span>Expires {{ $account->expires_at?->format('M j, Y') ?: 'not recorded' }}</span></td>
                                <td>
                                    @if($account->server?->provider === 'verpex' && $account->cpanel_username && $account->status === 'active')
                                        <form method="POST" action="{{ route('admin.hosting.accounts.suspend', $account) }}"
                                            onsubmit="return confirm('Suspend this WHM account?')">
                                            @csrf<button class="admin-button" type="submit">Suspend</button>
                                        </form>
                                    @elseif($account->server?->provider === 'verpex' && $account->cpanel_username && $account->status === 'suspended')
                                        <form method="POST" action="{{ route('admin.hosting.accounts.unsuspend', $account) }}"
                                            onsubmit="return confirm('Unsuspend this WHM account?')">
                                            @csrf<button class="admin-button admin-button-primary" type="submit">Unsuspend</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top:16px">{{ $accounts->links() }}</div>
        @endif
    </section>
@endsection
