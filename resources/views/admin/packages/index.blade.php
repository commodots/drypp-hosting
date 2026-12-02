@extends('layouts.app')
@section('title', 'Manage Packages')
@section('content')
    <div class="space-y-6">
        @if (session('success'))
            <div id="success-alert" class="admin-alert admin-alert-success">{{ session('success') }}</div>
        @endif

        <div class="admin-page-heading">
            <div>
                <h1>Subscription packages</h1>
                <p>Manage the plans available to your customers.</p>
            </div>
            <a href="{{ route('admin.packages.create') }}" class="admin-button admin-button-primary">+ Create New Package</a>
        </div>

        <section class="admin-panel !p-0">
            <div class="admin-table-wrap !border-0 !rounded-none">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Package Name</th>
                            <th>Type</th>
                            <th>Email Limit</th>
                            <th>Price (NGN)</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr>
                                <td><strong>{{ $package->name }}</strong></td>
                                <td class="capitalize">{{ str_replace('_', ' ', $package->type) }}</td>
                                <td>{{ number_format($package->email_limit) }}</td>
                                <td class="font-mono font-semibold text-blue-700">₦{{ number_format($package->price_ngn) }}</td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.packages.edit', $package) }}" class="admin-button">Edit</a>
                                        <form action="{{ route('admin.packages.destroy', $package) }}" method="POST" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="admin-button admin-button-danger"
                                                onclick="return confirm('Delete this package?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5"><div class="admin-empty">No subscription packages have been created yet.</div></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @push('scripts')
        <script>
            setTimeout(() => {
                const alert = document.getElementById('success-alert');
                if (alert) {
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 500);
                }
            }, 4000);
        </script>
    @endpush
@endsection
