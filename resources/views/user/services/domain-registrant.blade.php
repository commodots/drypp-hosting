@extends('layouts.app')
@section('title', 'Domain registrant details')
@section('content')
@php
    $apiRegisterable = data_get($requirements, 'json.apiRegisterable', data_get($requirements, 'json.response.apiRegisterable'));
    $requirementsAvailable = $requirements['successful'] ?? false;
    $canSubmit = $requirementsAvailable
        && in_array($apiRegisterable, [true, 'true', 'yes'], true)
        && $requirementsSupported;
@endphp
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <p class="text-sm font-semibold text-blue-700">DOMAIN REGISTRATION</p>
        <h1 class="mt-1 text-2xl font-bold text-slate-900">Registrant details for {{ $service->identifier }}</h1>
        <p class="mt-2 text-sm text-slate-600">The registrar and applicable registry require accurate contact information to register this domain.</p>
    </div>

    @if(!$requirementsAvailable)
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            We could not retrieve the current requirements for this extension. You may submit your details, but registration will not proceed until the registrar confirms its requirements.
        </div>
    @elseif($apiRegisterable === false || $apiRegisterable === 'false')
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            This extension cannot be registered through the registrar API. Contact support for assistance.
        </div>
    @elseif(!$canSubmit)
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            @if(!$requirementsSupported)
                This extension has additional registry eligibility requirements that Drypp's current form does not collect. Contact support before proceeding.
            @else
                The registrar did not confirm that this extension is eligible for API registration. Please try again later or contact support.
            @endif
        </div>
    @endif

    @if($registration->last_error_message)
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            {{ $registration->last_error_message }}
            @if($registration->status === 'unknown')
                Do not submit payment again; support will reconcile the registrar state before any further attempt.
            @endif
        </div>
    @endif

    @if($registration->status === 'unknown')
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            Do not submit another request yet. The registration result is uncertain and must be reconciled against the registrar account by support.
        </div>
    @elseif($canSubmit)
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('my-services.domain-registrant.store', $service) }}" class="space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach([
                    'first_name' => ['First name', 'text'],
                    'last_name' => ['Last name', 'text'],
                    'organization' => ['Organization (optional)', 'text'],
                    'email' => ['Registrant email', 'email'],
                    'phone' => ['Phone number', 'tel'],
                    'address_1' => ['Street address', 'text'],
                    'address_2' => ['Apartment / suite (optional)', 'text'],
                    'city' => ['City', 'text'],
                    'state' => ['State / region', 'text'],
                    'postal_code' => ['Postal code', 'text'],
                    'country' => ['Country code (2 letters)', 'text'],
                ] as $field => [$label, $type])
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $label }}
                        <input name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $field === 'email' ? auth()->user()->email : '') }}"
                            @if($field !== 'organization' && $field !== 'address_2') required @endif
                            @if($field === 'country') maxlength="2" placeholder="US" @endif
                            class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-blue-600 focus:ring-blue-600">
                        @error($field)<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </div>

            <label class="flex items-start gap-3 text-sm text-slate-600">
                <input type="checkbox" name="consent" value="1" required class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                <span>I confirm these details are accurate, authorize Drypp to share them with Porkbun and the applicable domain registry to register and manage this domain, and agree to Porkbun's domain registration agreement, applicable product terms, privacy policy and automatic-renewal terms. Contact details are encrypted in Drypp's database.</span>
            </label>
            @error('consent')<p class="text-xs text-red-600">{{ $message }}</p>@enderror

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                <a href="{{ route('my-services.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Back to My Services</a>
                <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">
                    Submit registrant details
                </button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
