@extends('layouts.app')
@section('title', 'Checkout')
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">Marketplace / Secure checkout</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900 md:text-3xl">Review your order</h1>
                <p class="mt-2 text-sm text-slate-500">One combined order and one secure payment.</p>
            </div>
            <a href="{{ route('cart.index') }}"
                class="inline-flex w-fit items-center rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                Back to cart
            </a>
        </div>

        @if (config('services.porkbun.sandbox') && $order->items->contains('item_type', 'domain_registration'))
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
                Sandbox order: use Paystack test credentials and a test payment method. Domain registration runs in Porkbun's isolated sandbox.
            </div>
        @endif

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1.55fr)_minmax(300px,0.8fr)]">
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-4 border-b border-slate-100 p-5 sm:flex-row sm:items-start sm:justify-between md:p-6">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Order {{ $order->order_number }}</p>
                        <h2 class="mt-2 break-words text-xl font-bold text-slate-900">
                            {{ $order->items->count() > 1 ? 'Marketplace order' : ($order->items->first()?->domain_name ?: $order->items->first()?->hostingPackage?->name ?: 'Drypp service') }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Items are priced and recorded in {{ strtoupper($order->currency ?: 'USD') }}.
                        </p>
                    </div>
                    @php
                        $statusClass = match ($order->status) {
                            'paid', 'fulfilled' => 'bg-green-100 text-green-800',
                            'payment_failed', 'cancelled', 'expired' => 'bg-red-100 text-red-800',
                            default => 'bg-amber-100 text-amber-800',
                        };
                    @endphp
                    <span class="inline-flex w-fit shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                        {{ str_replace('_', ' ', ucfirst($order->status)) }}
                    </span>
                </div>

                <div class="divide-y divide-slate-100 px-5 md:px-6">
                    @foreach ($order->items as $item)
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900">{{ ucwords(str_replace('_', ' ', $item->item_type)) }}</span>
                                    @if ($item->billing_period)
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">{{ ucfirst($item->billing_period) }}</span>
                                    @endif
                                </div>
                                <p class="mt-1 break-words text-sm text-slate-700">
                                    {{ $item->domain_name ?: $item->hostingPackage?->name ?: 'Service' }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">
                                    Fulfilment: {{ str_replace('_', ' ', ucfirst($item->fulfillment_status)) }}
                                </p>
                            </div>
                            <strong class="shrink-0 text-sm font-semibold text-slate-900">
                                {{ strtoupper($item->currency) }} {{ number_format((float) $item->line_total, 2) }}
                            </strong>
                        </div>
                    @endforeach
                </div>
            </section>

            <aside class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:sticky lg:top-24 md:p-6">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Payment summary</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $order->items->count() }} item(s)</p>
                </div>

                <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-4 text-base font-bold text-slate-900">
                    <span>Total due</span>
                    <span class="text-right">{{ $order->formattedAmount() }}</span>
                </div>

                <p class="text-sm leading-6 text-slate-600">
                    Payment is processed securely by Paystack in {{ strtoupper($order->currency ?: 'USD') }}. After payment confirmation, domains and hosting appear in My Services and follow their provider fulfilment workflows.
                </p>

                @if ($order->status === 'awaiting_payment' && $order->expires_at)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm leading-5 text-amber-900">
                        Pay before {{ $order->expires_at->format('M j, Y g:i A') }} to keep your domain and hosting reservations.
                    </div>
                @endif

                @if ($order->status === 'awaiting_payment')
                    <form method="POST" action="{{ route('checkout.pay', $order) }}">
                        @csrf
                        <button class="w-full rounded-lg bg-blue-700 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                            type="submit" data-loading-text="Opening Paystack...">
                            Pay once with Paystack
                        </button>
                    </form>
                @elseif (in_array($order->status, ['paid', 'fulfilled', 'partially_fulfilled', 'processing'], true))
                    <a class="block w-full rounded-lg bg-blue-700 px-4 py-3 text-center text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                        href="{{ route('my-services.index') }}">
                        View My Services
                    </a>
                @else
                    <a class="block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        href="{{ route('cart.index') }}">
                        Return to cart
                    </a>
                @endif
            </aside>
        </div>
    </div>
@endsection
