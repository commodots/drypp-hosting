@extends('layouts.app')
@section('title', 'Country Currency Settings')
@section('content')
    <div class="space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Country currency settings</h1>
                <p>Set the default display currency for each country. Nigeria defaults to NGN; the USD override is for development comparison.</p>
            </div>
        </div>

        @if (session('status'))
            <div class="admin-alert admin-alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="admin-alert admin-alert-error">{{ $errors->first() }}</div>
        @endif

        <section class="admin-panel">
            <h2>Development display and conversion</h2>
            <form method="POST" action="{{ route('admin.currencies.display') }}" class="flex flex-wrap items-end gap-4">
                @csrf
                @method('PUT')
                <div class="min-w-52">
                    <label for="ngn-per-usd" class="mb-1 block text-sm font-semibold text-slate-700">NGN per USD</label>
                    <input id="ngn-per-usd" class="w-full rounded-lg border-slate-300 focus:border-blue-500 focus:ring-blue-500"
                        type="number" name="ngn_per_usd" min="0.0001" step="0.0001"
                        value="{{ old('ngn_per_usd', $display->ngn_per_usd) }}" required>
                    <p class="mt-1 text-xs text-slate-500">Set a rate for development comparison. It is not a live FX quote.</p>
                </div>
                <label class="flex items-center gap-2 pb-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" name="development_usd_override" value="1"
                        @checked(old('development_usd_override', $display->development_usd_override))>
                    Force USD display during development
                </label>
                <button class="admin-button admin-button-primary">Save display settings</button>
            </form>
        </section>

        <section class="admin-panel !p-0">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="!mb-0">Country currencies</h2>
            </div>
            <div class="admin-table-wrap !border-0 !rounded-none">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Country</th>
                            <th>Country code</th>
                            <th>Currency</th>
                            <th>Symbol</th>
                            <th>Active</th>
                            <th>Save</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($countries as $country)
                            @php($formId = 'currency-country-' . $country->id)
                            <tr>
                                <td>
                                    <form id="{{ $formId }}" method="POST" action="{{ route('admin.currencies.country.update', $country) }}">
                                        @csrf
                                        @method('PUT')
                                    </form>
                                    <input form="{{ $formId }}" class="w-44 rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                        name="country_name" value="{{ $country->country_name }}" required aria-label="Country name">
                                </td>
                                <td class="font-mono">{{ $country->country_code }}</td>
                                <td>
                                    <input form="{{ $formId }}" class="w-24 rounded-lg border-slate-300 text-sm uppercase focus:border-blue-500 focus:ring-blue-500"
                                        name="currency_code" value="{{ $country->currency_code }}" required aria-label="Currency code">
                                </td>
                                <td>
                                    <input form="{{ $formId }}" class="w-20 rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                        name="currency_symbol" value="{{ $country->currency_symbol }}" required aria-label="Currency symbol">
                                </td>
                                <td>
                                    <input form="{{ $formId }}" type="checkbox" name="is_active" value="1"
                                        @checked($country->is_active) aria-label="Currency active">
                                </td>
                                <td><button form="{{ $formId }}" class="admin-button admin-button-primary">Save</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-panel">
            <h2>Add country</h2>
            <form method="POST" action="{{ route('admin.currencies.country.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-5">
                @csrf
                <input class="rounded-lg border-slate-300 focus:border-blue-500 focus:ring-blue-500" name="country_code" placeholder="ISO code (NG)" maxlength="2" required>
                <input class="rounded-lg border-slate-300 focus:border-blue-500 focus:ring-blue-500" name="country_name" placeholder="Country name" required>
                <input class="rounded-lg border-slate-300 focus:border-blue-500 focus:ring-blue-500" name="currency_code" placeholder="Currency (NGN)" maxlength="3" required>
                <input class="rounded-lg border-slate-300 focus:border-blue-500 focus:ring-blue-500" name="currency_symbol" placeholder="Symbol (₦)" maxlength="8" required>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" name="is_active" value="1" checked> Active
                </label>
                <div class="md:col-span-5">
                    <button class="admin-button admin-button-primary">Add country currency</button>
                </div>
            </form>
        </section>
    </div>
@endsection
