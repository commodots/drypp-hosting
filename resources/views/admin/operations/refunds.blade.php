@extends('layouts.app')
@section('title', 'Refund Requests')
@section('content')
    <div class="admin-page-heading">
        <div><h1>Refund Requests</h1><p>Track refund requests against verified orders. Processing occurs in Paystack and is recorded separately.</p></div>
    </div>
    <section class="admin-panel">
        <form method="GET" action="{{ route('admin.refunds.index') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="refund-search">Search refund requests</label>
            <input id="refund-search" name="q" type="search" value="{{ $search }}" placeholder="Order, payment reference, or customer email" class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
        </form>
        @if($refundRequests->isEmpty())
            <div class="admin-empty">No refund requests found.</div>
        @else
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Reason</th><th>Status</th><th>Requested</th></tr></thead>
                <tbody>@foreach($refundRequests as $refund)
                    <tr>
                        <td><a class="underline" href="{{ route('admin.orders.show', $refund->order) }}">{{ $refund->order?->order_number }}</a></td>
                        <td>{{ $refund->order?->user?->name }}<br><span>{{ $refund->order?->user?->email }}</span></td>
                        <td>{{ strtoupper($refund->currency) }} {{ number_format($refund->amount_minor / 100, 2) }}</td>
                        <td>{{ $refund->reason }}</td>
                        <td>
                            {{ ucfirst($refund->status) }}
                            @if($refund->provider_reference)<br><span>{{ $refund->provider_reference }}</span>@endif
                            @if(in_array($refund->status, ['pending', 'approved'], true))
                                <form method="POST" action="{{ route('admin.refunds.review', $refund) }}" class="mt-2 space-y-2">
                                    @csrf @method('PATCH')
                                    <label class="sr-only" for="refund-status-{{ $refund->id }}">Review status</label>
                                    <select id="refund-status-{{ $refund->id }}" name="status" required class="rounded-lg border border-slate-300 p-2">
                                        @if($refund->status === 'pending')
                                            <option value="approved">Approve for manual processing</option>
                                            <option value="rejected">Reject</option>
                                        @else
                                            <option value="processed">Record processed</option>
                                            <option value="rejected">Reject</option>
                                        @endif
                                    </select>
                                    <input name="provider_reference" maxlength="180" placeholder="Required for processed refund" class="w-full rounded-lg border border-slate-300 p-2">
                                    <textarea name="resolution_note" required maxlength="2000" rows="2" placeholder="Review outcome" class="w-full rounded-lg border border-slate-300 p-2"></textarea>
                                    <button class="admin-button" type="submit">Save review</button>
                                </form>
                            @endif
                        </td>
                        <td>{{ $refund->created_at->format('M j, Y H:i') }}</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div style="margin-top:16px">{{ $refundRequests->links() }}</div>
        @endif
    </section>
@endsection
