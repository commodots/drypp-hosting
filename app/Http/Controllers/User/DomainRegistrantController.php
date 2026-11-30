<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\RegisterPorkbunDomain;
use App\Models\DomainRegistration;
use App\Models\UserService;
use App\Services\Domain\PorkbunClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class DomainRegistrantController extends Controller
{
    public function edit(UserService $service, Request $request, PorkbunClient $porkbun)
    {
        abort_unless($service->user_id === $request->user()->id
            && $service->service_type === 'domain'
            && $service->orderItem?->item_type === 'domain_registration'
            && $service->order?->paid_at, 404);

        $registration = DomainRegistration::firstOrCreate(
            ['service_order_item_id' => $service->service_order_item_id],
            ['user_id' => $request->user()->id]
        );
        $domain = strtolower((string) $service->identifier);
        $tld = substr(strrchr($domain, '.'), 1);
        $pricing = $porkbun->pricing();
        foreach (array_keys(data_get($pricing, 'json.response', [])) as $candidateTld) {
            $candidateTld = strtolower((string) $candidateTld);
            if (str_ends_with($domain, '.'.$candidateTld) && strlen($candidateTld) > strlen($tld)) {
                $tld = $candidateTld;
            }
        }
        $requirements = $tld !== '' ? $porkbun->registrationRequirements($tld) : ['successful' => false, 'json' => []];
        $apiRegisterable = data_get(
            $requirements,
            'json.apiRegisterable',
            data_get($requirements, 'json.response.apiRegisterable')
        );
        $registryFields = data_get($requirements, 'json.registryRequirements.properties', []);
        $requirementsSupported = ! is_array($registryFields) || $registryFields === [];

        return view('user.services.domain-registrant', compact(
            'service',
            'registration',
            'requirements',
            'apiRegisterable',
            'requirementsSupported'
        ));
    }

    public function store(UserService $service, Request $request)
    {
        abort_unless($service->user_id === $request->user()->id
            && $service->service_type === 'domain'
            && $service->orderItem?->item_type === 'domain_registration'
            && $service->order?->paid_at, 404);

        $contact = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'organization' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'address_1' => ['required', 'string', 'max:255'],
            'address_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'size:2'],
            'consent' => ['accepted'],
        ]);
        unset($contact['consent']);

        $registration = DomainRegistration::firstOrCreate(
            ['service_order_item_id' => $service->service_order_item_id],
            ['user_id' => $request->user()->id]
        );
        if (in_array($registration->status, ['processing', 'queued', 'registered'], true)) {
            return back()->with('status', 'This domain registration is already queued, processing, or complete.');
        }
        if ($registration->status === 'unknown') {
            return back()->withErrors([
                'registration' => 'This registration has an uncertain registrar outcome. It must be reconciled by support before another registration attempt.',
            ]);
        }

        $registration->update([
            'contact_data' => $contact,
            'consent_at' => now(),
            'status' => 'queued',
            'last_error_code' => null,
            'last_error_message' => null,
        ]);
        UserService::query()->whereKey($service->id)->update(['status' => 'pending_registration']);
        $service->orderItem?->setFulfillmentStatus('pending_registration');

        try {
            RegisterPorkbunDomain::dispatch($registration->id);
        } catch (Throwable $exception) {
            report($exception);
            Log::error('Domain registration job dispatch failed.', [
                'domain_registration_id' => $registration->id,
                'service_order_item_id' => $service->service_order_item_id,
            ]);
            $registration->update([
                'status' => 'registration_failed',
                'last_error_code' => 'dispatch_failed',
                'last_error_message' => 'The registration could not be queued. Please retry or contact support.',
            ]);
            $service->orderItem?->setFulfillmentStatus('registration_failed');
            UserService::query()->whereKey($service->id)->update(['status' => 'registration_failed']);

            return back()->withErrors([
                'registration' => 'We could not start domain registration. Please retry or contact support.',
            ]);
        }

        return redirect()->route('my-services.index')
            ->with('status', 'Your domain registration details were submitted. We will update My Services when the registrar confirms it.');
    }
}
