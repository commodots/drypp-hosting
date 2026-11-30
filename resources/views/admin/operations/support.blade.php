@extends('layouts.app')
@section('title', 'Support Tickets')
@section('content')
    <div class="admin-page-heading">
        <div><h1>Support Tickets</h1><p>Record support cases and internal notes against customer accounts and orders.</p></div>
    </div>
    <section class="admin-panel">
        <h2>Record a ticket</h2>
        <form method="POST" action="{{ route('admin.support.tickets.store') }}" class="grid gap-3 md:grid-cols-2">
            @csrf
            <label class="text-sm">Customer email
                <input type="email" name="customer_email" value="{{ old('customer_email') }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="text-sm">Order number or payment reference (optional)
                <input name="order_reference" value="{{ old('order_reference') }}" maxlength="120" class="mt-1 w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="text-sm md:col-span-2">Subject
                <input name="subject" value="{{ old('subject') }}" required maxlength="180" class="mt-1 w-full rounded-lg border border-slate-300 p-2">
            </label>
            <label class="text-sm md:col-span-2">Customer issue summary
                <textarea name="description" rows="3" maxlength="5000" required class="mt-1 w-full rounded-lg border border-slate-300 p-3">{{ old('description') }}</textarea>
            </label>
            <div><button class="admin-button admin-button-primary" type="submit">Create ticket</button></div>
        </form>
    </section>
    <section class="admin-panel">
        <form method="GET" action="{{ route('admin.support.index') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="ticket-search">Search tickets</label>
            <input id="ticket-search" type="search" name="q" value="{{ $search }}" placeholder="Subject, email, order or payment reference" class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
        </form>
        @if($tickets->isEmpty())
            <div class="admin-empty">No support tickets found.</div>
        @else
            @foreach($tickets as $ticket)
                <article class="border-b border-slate-100 py-4 last:border-0">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">#{{ $ticket->id }} · {{ $ticket->subject }}</h2>
                            <p class="text-sm text-slate-600">{{ $ticket->user?->name }} · {{ $ticket->user?->email }}
                                @if($ticket->order) · <a class="underline" href="{{ route('admin.orders.show', $ticket->order) }}">{{ $ticket->order->order_number }}</a>@endif
                            </p>
                            <p class="mt-2 whitespace-pre-wrap">{{ $ticket->description }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.support.tickets.status', $ticket) }}" class="flex gap-2">
                            @csrf @method('PATCH')
                            <label class="sr-only" for="ticket-status-{{ $ticket->id }}">Ticket status</label>
                            <select id="ticket-status-{{ $ticket->id }}" name="status" class="rounded-lg border border-slate-300 p-2">
                                @foreach(['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $value => $label)
                                    <option value="{{ $value }}" @selected($ticket->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button class="admin-button" type="submit">Update</button>
                        </form>
                    </div>
                    @foreach($ticket->notes as $note)
                        <div class="mt-2 rounded-lg bg-slate-50 p-3">
                            <p class="whitespace-pre-wrap">{{ $note->body }}</p>
                            <small class="text-slate-500">{{ $note->admin?->name ?: 'Former admin' }} · {{ $note->created_at->format('M j, Y H:i') }}</small>
                        </div>
                    @endforeach
                    <form method="POST" action="{{ route('admin.support.tickets.notes.store', $ticket) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <label class="sr-only" for="ticket-note-{{ $ticket->id }}">Internal note</label>
                        <input id="ticket-note-{{ $ticket->id }}" name="body" required maxlength="5000" placeholder="Internal support note" class="min-w-[220px] flex-1 rounded-lg border border-slate-300 p-2">
                        <button class="admin-button" type="submit">Add note</button>
                    </form>
                </article>
            @endforeach
            <div style="margin-top:16px">{{ $tickets->links() }}</div>
        @endif
    </section>
    <section class="admin-panel">
        <h2>Recent customer notes</h2>
        @forelse($recentNotes as $note)
            <div class="border-b border-slate-100 py-2 last:border-0">
                <p class="whitespace-pre-wrap">{{ $note->body }}</p>
                <small class="text-slate-500">{{ $note->user?->email }} · {{ $note->admin?->name ?: 'Former admin' }} · {{ $note->created_at->format('M j, Y H:i') }}</small>
            </div>
        @empty
            <p class="text-sm text-slate-500">No support notes recorded.</p>
        @endforelse
    </section>
@endsection
