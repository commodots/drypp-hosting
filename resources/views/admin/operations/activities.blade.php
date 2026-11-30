@extends('layouts.app')
@section('title', 'Admin Activity')
@section('content')
    <div class="admin-page-heading">
        <div><h1>Admin Activity</h1><p>Audit trail for sensitive administration actions.</p></div>
    </div>
    <section class="admin-panel">
        <form method="GET" action="{{ route('admin.activities.index') }}" class="flex flex-wrap gap-2 mb-4">
            <label class="sr-only" for="activity-search">Search activity</label>
            <input id="activity-search" name="q" type="search" value="{{ $search }}" placeholder="Action, record type or result" class="rounded-lg border border-slate-300 px-3 py-2">
            <button class="admin-button admin-button-primary" type="submit">Search</button>
        </form>
        @if($activities->isEmpty())
            <div class="admin-empty">No admin activity has been recorded.</div>
        @else
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Record</th><th>Result</th><th>Details</th></tr></thead>
                <tbody>@foreach($activities as $activity)
                    <tr>
                        <td>{{ $activity->created_at->format('M j, Y H:i:s') }}</td>
                        <td>{{ $activity->admin?->name ?: 'Former admin' }}<br><span>{{ $activity->admin?->email }}</span></td>
                        <td>{{ $activity->action }}</td>
                        <td>{{ $activity->subject_type }} #{{ $activity->subject_id ?: '—' }}</td>
                        <td>{{ ucfirst($activity->result) }}</td>
                        <td>{{ collect($activity->metadata)->map(fn ($value, $key) => $key.': '.(is_scalar($value) ? $value : json_encode($value)))->implode(' · ') ?: '—' }}<br><span>{{ $activity->ip_address }}</span></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div style="margin-top:16px">{{ $activities->links() }}</div>
        @endif
    </section>
@endsection
