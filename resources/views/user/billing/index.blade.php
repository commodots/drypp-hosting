@extends('layouts.app')
@section('title', 'Billing & Orders')
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <section class="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-indigo-900 p-6 text-white shadow md:p-8">
            <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-200">Account overview</p>
                    <h1 class="mt-2 text-2xl font-bold md:text-3xl">Billing &amp; orders</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">
                        Keep track of your Drypp services and continue any orders in progress.
                    </p>
                </div>
                <a href="{{ route('my-services.index') }}"
                    class="inline-flex items-center justify-center rounded-lg bg-white px-4 py-3 text-sm font-semibold text-slate-900 hover:bg-blue-50">
                    View my services
                </a>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
            <div class="mx-auto max-w-2xl text-center">
                <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-blue-50 text-2xl text-blue-700" aria-hidden="true">▤</div>
                <p class="mt-5 text-xs font-semibold uppercase tracking-widest text-blue-700">Billing workspace</p>
                <h2 class="mt-2 text-xl font-bold text-slate-900">Your billing overview is being prepared</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600">
                    Billing history and order summaries are not available here yet. Your active services remain in My Services, and unpaid items can be reviewed in your cart.
                </p>
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('my-services.index') }}"
                        class="inline-flex items-center rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">
                        Go to my services
                    </a>
                    <a href="{{ route('cart.index') }}"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Review cart
                    </a>
                </div>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-indigo-50 text-lg text-indigo-700" aria-hidden="true">▣</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Active services</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">View service status and details for products on your account.</p>
                <a href="{{ route('my-services.index') }}" class="mt-4 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">
                    Open my services <span class="ml-1" aria-hidden="true">→</span>
                </a>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-cyan-50 text-lg text-cyan-700" aria-hidden="true">🛒</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Orders in progress</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Review items waiting for checkout or payment in your cart.</p>
                <a href="{{ route('cart.index') }}" class="mt-4 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">
                    Open cart <span class="ml-1" aria-hidden="true">→</span>
                </a>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-lg text-emerald-700" aria-hidden="true">✓</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Secure checkout</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Payment options and order totals are shown before you confirm checkout.</p>
                <a href="{{ route('hosting.index') }}" class="mt-4 inline-flex text-sm font-semibold text-blue-700 hover:text-blue-900">
                    Browse services <span class="ml-1" aria-hidden="true">→</span>
                </a>
            </article>
        </section>
    </div>
@endsection
