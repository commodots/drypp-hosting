@extends('layouts.app')
@section('title', 'Edit Package: ' . $package->name)
@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Edit subscription package</h1>
                <p>Update settings for {{ $package->name }}.</p>
            </div>
        </div>

        <section class="admin-panel">
            <form action="{{ route('admin.packages.update', $package) }}" method="POST" class="space-y-5">
                @csrf
                @method('PUT')

                <div>
                    <label for="package-name" class="mb-1 block text-sm font-semibold text-slate-700">Package Name</label>
                    <input id="package-name" type="text" name="name" value="{{ old('name', $package->name) }}"
                        class="w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500" required>
                </div>

                <div>
                    <label for="package-type" class="mb-1 block text-sm font-semibold text-slate-700">Package Type</label>
                    <select id="package-type" name="type"
                        class="w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="cold_email" {{ old('type', $package->type) == 'cold_email' ? 'selected' : '' }}>Cold Email</option>
                        <option value="email_marketing" {{ old('type', $package->type) == 'email_marketing' ? 'selected' : '' }}>Email Marketing</option>
                    </select>
                </div>

                <div>
                    <label for="email-limit" class="mb-1 block text-sm font-semibold text-slate-700">Email Limit</label>
                    <input id="email-limit" type="text" name="email_limit" value="{{ old('email_limit', $package->email_limit) }}"
                        class="number-format w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500" required>
                </div>

                <div>
                    <label for="price-ngn" class="mb-1 block text-sm font-semibold text-slate-700">Price (NGN)</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-500">₦</span>
                        <input id="price-ngn" type="text" name="price_ngn" value="{{ old('price_ngn', $package->price_ngn) }}"
                            class="number-format w-full rounded-lg border-slate-300 pl-7 shadow-sm focus:border-blue-500 focus:ring-blue-500" required>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-200 pt-5">
                    <a href="{{ route('admin.packages.index') }}" class="admin-button">Cancel</a>
                    <button type="submit" data-loading-text="Updating package..." class="admin-button admin-button-primary">
                        Update Package
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
