@extends('layouts.app')
@section('title', 'Service Orders')
@section('content')
    <div class="admin-page-heading">
        <div><h1>Service Orders</h1><p>Search orders by order number, payment reference, or customer email.</p></div>
    </div>
    <section class="admin-panel">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="order-search">Search orders</label>
            <input id="order-search" type="search" name="q" value="{{ $search }}"
                placeholder="Order number, payment reference, or email" class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
            @if($search !== '')<a class="admin-button" href="{{ route('admin.orders.index') }}">Clear</a>@endif
        </form>
        @if($orders->isEmpty())
            <div class="admin-empty">No matching orders found.</div>
        @else
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Amount</th><th>Payment</th><th>Fulfilment</th><th>Action</th></tr></thead>
                <tbody>
                @foreach($orders as $order)
                    <tr>
                        <td><strong>{{ $order->order_number }}</strong><br><span>{{ $order->created_at?->format('M j, Y H:i') }}</span></td>
                        <td>{{ $order->user?->name ?: 'Customer unavailable' }}<br><span>{{ $order->user?->email }}</span></td>
                        <td>
                            @foreach($order->items as $item)
                                <div>{{ $item->quantity }} × {{ $item->domain_name ?: $item->hostingPackage?->name ?: str_replace('_', ' ', $item->item_type) }}</div>
                            @endforeach
                        </td>
                        <td>{{ $order->formattedAmount() }}</td>
                        <td>{{ str_replace('_', ' ', ucfirst($order->status)) }}<br>
                            <span>{{ $order->payment_reference ?: 'No payment reference' }}</span>
                        </td>
                        <td>{{ $order->items->map(fn ($item) => $item->fulfillment_status)->filter()->unique()->implode(', ') ?: '—' }}</td>
                        <td><a class="admin-button" href="{{ route('admin.orders.show', $order) }}">Full details</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div style="margin-top:16px">{{ $orders->links() }}</div>
        @endif
    </section>
@endsection
