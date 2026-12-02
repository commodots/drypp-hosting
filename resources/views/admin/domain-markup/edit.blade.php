@extends('layouts.app')
@section('title', 'Domain Markup Settings')
@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="admin-page-heading">
            <div>
                <h1>Domain markup settings</h1>
                <p>
                    Set the default percentage added to the registrar’s domain registration cost. This default applies
                    when a TLD does not have its own percentage markup configured.
                </p>
            </div>
        </div>

        @if (session('status'))
            <div class="admin-alert admin-alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="admin-alert admin-alert-error">{{ $errors->first() }}</div>
        @endif

        <section class="admin-panel">
            <form method="POST" action="{{ route('admin.domain-markup.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div>
                    <label for="default_markup_percent" class="mb-2 block text-sm font-semibold text-slate-700">
                        Default markup (%)
                    </label>
                    <div class="flex items-center gap-3">
                        <input id="default_markup_percent" name="default_markup_percent" type="number" min="0" max="100"
                            step="1" required value="{{ old('default_markup_percent', $markup->default_markup_percent) }}"
                            class="w-full max-w-xs rounded-lg border-slate-300 px-4 py-3 focus:border-blue-500 focus:ring-blue-500">
                        <span class="text-slate-600">%</span>
                    </div>
                    <p class="mt-2 text-xs leading-5 text-slate-500">
                        Initial default: 40%. A cost of ₦10,000 with 40% markup is displayed at ₦14,000 before any fixed
                        markup or applicable taxes.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5">
                    <button type="submit" class="admin-button admin-button-primary">Save markup</button>
                    <a href="{{ route('admin.hosting.index') }}" class="admin-button">Back to Hosting Admin</a>
                </div>
            </form>
        </section>
    </div>
@endsection
