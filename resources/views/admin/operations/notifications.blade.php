@extends('layouts.app')
@section('title', 'Customer Notifications')
@section('content')
    <div class="admin-page-heading">
        <div><h1>Customer Notifications</h1><p>Send in-app messages and queue auditable plain-text email copies.</p></div>
    </div>
    <section class="admin-panel">
        <h2>Send a notification</h2>
        <form method="POST" action="{{ route('admin.notifications.store') }}" class="space-y-3">
            @csrf
            <label class="block text-sm">Customer email
                <input type="email" name="customer_email" value="{{ old('customer_email') }}" maxlength="255" required class="mt-1 w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="block text-sm">Subject
                <input name="subject" value="{{ old('subject') }}" maxlength="180" required class="mt-1 w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="block text-sm">Message
                <textarea name="body" rows="5" maxlength="10000" required class="mt-1 w-full rounded-lg border border-slate-300 p-3">{{ old('body') }}</textarea>
            </label>
            <button class="admin-button admin-button-primary" type="submit">Send in-app message</button>
        </form>
    </section>
    <section class="admin-panel">
        <form method="GET" action="{{ route('admin.notifications.index') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="notification-search">Search notifications</label>
            <input id="notification-search" type="search" name="q" value="{{ $search }}" placeholder="Customer email or subject" class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
        </form>
        @if($notifications->isEmpty())
            <div class="admin-empty">No customer notifications recorded.</div>
        @else
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Customer</th><th>Subject</th><th>Message</th><th>Email status</th><th>Sent by / at</th></tr></thead>
                <tbody>@foreach($notifications as $notification)
                    <tr>
                        <td>{{ $notification->user?->name ?: 'Customer unavailable' }}<br><span>{{ $notification->recipient_email }}</span></td>
                        <td>{{ $notification->subject }}</td>
                        <td class="whitespace-pre-wrap">{{ \Illuminate\Support\Str::limit($notification->body, 240) }}</td>
                        <td>{{ ucfirst($notification->status) }} @if($notification->error_code)<br><span>{{ $notification->error_code }}</span>@endif</td>
                        <td>{{ $notification->sender?->name ?: 'Former admin' }}<br><span>{{ $notification->sent_at?->format('M j, Y H:i') ?: $notification->created_at->format('M j, Y H:i') }}</span></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div style="margin-top:16px">{{ $notifications->links() }}</div>
        @endif
    </section>
@endsection
