@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <section class="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-indigo-900 p-6 text-white shadow md:p-8">
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-200">Your account</p>
            <h1 class="mt-2 text-2xl font-bold md:text-3xl">Notifications</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">
                Messages from the Drypp team and important updates about your services.
            </p>
        </section>

        <section class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Messages from the Drypp team</h2>
                <p class="mt-1 text-sm text-slate-600">Direct messages sent to your account.</p>
            </div>
            @forelse ($messages as $message)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">{{ $message->subject }}</h3>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $message->sender?->name ?: 'Drypp Support' }}
                                · {{ ($message->sent_at ?: $message->created_at)->format('M j, Y · g:i A') }}
                            </p>
                        </div>
                        <span class="inline-flex w-fit rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">Delivered</span>
                    </div>
                    <p class="mt-4 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $message->body }}</p>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-8 text-center">
                    <p class="text-sm font-semibold text-slate-800">No direct messages yet</p>
                    <p class="mt-1 text-sm text-slate-500">Messages from the Drypp team will appear here.</p>
                </div>
            @endforelse
            @if ($messages->hasPages())
                <div>{{ $messages->links() }}</div>
            @endif
        </section>

        <section class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Service updates</h2>
                <p class="mt-1 text-sm text-slate-600">Important updates about orders, domains, and hosting.</p>
            </div>
            @forelse ($serviceUpdates as $update)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">{{ $update->subject }}</h3>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ ($update->sent_at ?: $update->created_at)->format('M j, Y · g:i A') }}
                            </p>
                        </div>
                        <span class="inline-flex w-fit rounded-full bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-800">Service update</span>
                    </div>
                    @if (data_get($update->payload, 'greeting'))
                        <p class="mt-4 text-sm text-slate-700">{{ data_get($update->payload, 'greeting') }}</p>
                    @endif
                    <div class="mt-2 space-y-2 text-sm leading-6 text-slate-700">
                        @foreach (data_get($update->payload, 'lines', []) as $line)
                            <p>{{ $line }}</p>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-8 text-center">
                    <p class="text-sm font-semibold text-slate-800">No service updates yet</p>
                    <p class="mt-1 text-sm text-slate-500">Updates will appear here when sent.</p>
                </div>
            @endforelse
            @if ($serviceUpdates->hasPages())
                <div>{{ $serviceUpdates->links() }}</div>
            @endif
        </section>
    </div>
@endsection
