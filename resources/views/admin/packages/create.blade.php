@extends('layouts.app')
@section('title', 'Create New Package')
@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Add a subscription package</h1>
                <p>Configure the plan name, monthly allowance, and price.</p>
            </div>
        </div>

        <section class="admin-panel">
            <form action="{{ route('admin.packages.store') }}" method="POST" class="space-y-5">
                @csrf
                <div>
                    <label for="package-name" class="mb-1 block text-sm font-semibold text-slate-700">Package Name</label>
                    <input id="package-name" type="text" name="name" value="{{ old('name') }}"
                        class="w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                        placeholder="e.g. Pro Plan" required>
                </div>

                <div>
                    <label for="package-type" class="mb-1 block text-sm font-semibold text-slate-700">Package Type</label>
                    <select id="package-type" name="type"
                        class="w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="cold_email" {{ old('type') == 'cold_email' ? 'selected' : '' }}>Cold Email</option>
                        <option value="email_marketing" {{ old('type') == 'email_marketing' ? 'selected' : '' }}>Email Marketing</option>
                    </select>
                </div>

                <div>
                    <label for="email-limit" class="mb-1 block text-sm font-semibold text-slate-700">Email Limit</label>
                    <input id="email-limit" type="text" name="email_limit" value="{{ old('email_limit', '0') }}"
                        class="number-format w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500" required>
                    <p class="mt-1 text-xs text-slate-500">Maximum emails per month</p>
                </div>

                <div>
                    <label for="price-ngn" class="mb-1 block text-sm font-semibold text-slate-700">Price (NGN)</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-500">₦</span>
                        <input id="price-ngn" type="text" name="price_ngn" value="{{ old('price_ngn', '0') }}"
                            class="number-format w-full rounded-lg border-slate-300 pl-7 shadow-sm focus:border-blue-500 focus:ring-blue-500" required>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-200 pt-5">
                    <a href="{{ route('admin.packages.index') }}" class="admin-button">Cancel</a>
                    <button type="submit" data-loading-text="Creating package..." class="admin-button admin-button-primary">
                        Create Package
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
