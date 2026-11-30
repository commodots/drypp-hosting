@extends('layouts.app')
@section('title', 'Provisioning Queue')
@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Provisioning Queue</h1>
            <p>Track pending and failed hosting account jobs. Retries are available only for paid orders.</p>
        </div>
        <a class="admin-button" href="{{ route('admin.hosting.accounts') }}">All hosting accounts</a>
    </div>
    <section class="admin-panel">
        <h2>Pending and failed provisioning</h2>
        @if ($accounts->isEmpty())
            <div class="admin-empty">The provisioning queue is clear.</div>
        @else
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Domain / WHM account</th>
                            <th>Customer</th>
                            <th>Package / server</th>
                            <th>Order</th>
                            <th>Status</th>
                            <th>Last error</th>
                            <th>cPanel username / WHM ID</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td><strong>{{ $account->domain_name }}</strong></td>
                                <td>{{ $account->user?->name }}<br><span>{{ $account->user?->email }}</span></td>
                                <td>{{ $account->package?->name ?: '—' }}<br><span>{{ $account->server?->name ?: 'Unassigned' }}</span>
                                </td>
                                <td>{{ $account->order?->order_number ?: '—' }}<br><span>{{ $account->order?->status ?: 'Order unavailable' }}</span>
                                </td>
                                <td><span class="admin-status"
                                        data-state="{{ $account->status === 'provisioning_failed' ? 'failed' : 'pending' }}">{{ str_replace('_', ' ', ucfirst($account->status)) }}</span>
                                </td>
                                <td>{{ $account->status === 'provisioning_failed' ? \Illuminate\Support\Str::limit(data_get($account->provider_metadata, 'last_error', data_get($account->provider_metadata, 'dispatch_error', 'No error detail recorded.')), 90) : '—' }}
                                </td>
                                <td>{{ $account->cpanel_username ?: '—' }}<br><span>WHM ID: {{ $account->external_account_id ?: '—' }}</span></td>
                                <td>
                                    <div class="flex flex-col gap-2">
                                        @if ($account->status === 'provisioning_failed' && in_array($account->order?->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled'], true))
                                            <form method="POST" action="{{ route('admin.provisioning.retry', $account) }}"
                                                onsubmit="return confirm('Retry this hosting account? WHM will be checked before any account creation.')">
                                                @csrf<button class="admin-button admin-button-primary" type="submit">Retry</button></form>
                                        @elseif($account->status === 'provisioning_failed')
                                            <span>Paid order required</span>
                                        @else
                                            <span>Queued</span>
                                        @endif
                                        @if(in_array($account->status, ['pending_provisioning', 'provisioning_failed'], true)
                                            && in_array($account->order?->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled'], true))
                                            <form method="POST" action="{{ route('admin.provisioning.reconcile', $account) }}"
                                                onsubmit="return confirm('Check WHM for an existing account? This action will not create one.')">
                                                @csrf<button class="admin-button" type="submit">Reconcile</button></form>
                                        @endif
                                        @if($account->activated_at)
                                            <span>Activated {{ $account->activated_at->format('M j, Y H:i') }}</span>
                                        @endif
                                    </div>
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
