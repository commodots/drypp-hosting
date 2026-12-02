@extends('layouts.app')
@section('title', 'Admin Dashboard')
@section('content')
    <div class="space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Admin overview</h1>
                <p>Monitor account activity, campaign delivery, and service operations.</p>
            </div>
            <a class="admin-button admin-button-primary" href="{{ route('admin.hosting.index') }}">Hosting Control Centre</a>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Total Users', $totalUsers, 'border-t-blue-500'],
                ['Active Campaigns', $activeCampaigns, 'border-t-blue-500'],
                ['Emails Sent Today', number_format($emailsToday), 'border-t-cyan-500'],
                ['SMTP Health', $smtpHealth . ' Online', 'border-t-blue-500'],
                ['Hosting Accounts', $hostingAccounts, 'border-t-blue-500'],
                ['Provisioning Failures', $provisioningFailures, 'border-t-red-500'],
                ['Orders Awaiting Payment', $awaitingServiceOrders, 'border-t-cyan-500'],
            ] as [$label, $value, $accentClass])
                <article class="rounded-2xl border border-slate-200 border-t-4 bg-white p-5 shadow-sm {{ $accentClass }}">
                    <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ $label }}</h2>
                    <p class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900">{{ $value }}</p>
                </article>
            @endforeach
        </div>

        <nav aria-label="Administration shortcuts" class="flex flex-wrap gap-2">
            <a class="admin-button" href="{{ route('admin.provisioning.index') }}">Provisioning queue</a>
            <a class="admin-button" href="{{ route('admin.customers.index') }}">Customers</a>
            <a class="admin-button" href="{{ route('admin.payments.index') }}">Payments</a>
            <a class="admin-button" href="{{ route('admin.orders.index') }}">Orders</a>
            <a class="admin-button" href="{{ route('admin.support.index') }}">Support tickets</a>
            <a class="admin-button" href="{{ route('admin.activities.index') }}">Admin activity</a>
        </nav>

        <section class="admin-panel">
            <h2>Inbox Health &amp; Deliverability</h2>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Inbox</th>
                            <th>Health Score</th>
                            <th>Stats (24h)</th>
                            <th>Placement</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($smtps as $smtp)
                            <tr>
                                <td><strong>{{ $smtp->name }}</strong></td>
                                <td>
                                    <div class="h-2 w-24 overflow-hidden rounded-full bg-slate-200">
                                        <div class="h-2 rounded-full {{ $smtp->health_score < 40 ? 'bg-red-500' : ($smtp->health_score < 75 ? 'bg-yellow-500' : 'bg-green-500') }}"
                                            style="width: {{ $smtp->health_score }}%"></div>
                                    </div>
                                    <span class="text-xs font-bold text-slate-600">{{ $smtp->health_score }}%</span>
                                </td>
                                <td>
                                    Sent: {{ $smtp->sent_last_24h }} | Opens: {{ $smtp->opens_last_24h }} | Bounces:
                                    {{ $smtp->bounces_last_24h }}
                                </td>
                                <td>
                                    <span class="font-bold text-emerald-700">Inbox: {{ $smtp->inbox_hits ?? 0 }}</span> /
                                    <span class="font-bold text-red-600">Spam: {{ $smtp->spam_hits ?? 0 }}</span>
                                </td>
                                <td>
                                    @if ($smtp->is_blocked)
                                        <span class="admin-status" data-state="failed">Blocked</span>
                                    @elseif($smtp->health_score < 50)
                                        <span class="admin-status" data-state="pending">Warning</span>
                                    @else
                                        <span class="admin-status" data-state="active">Healthy</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">No SMTP servers have been configured.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
