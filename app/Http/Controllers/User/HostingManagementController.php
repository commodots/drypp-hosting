<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\HostingAccount;
use App\Models\UserService;
use Illuminate\Http\Request;

class HostingManagementController extends Controller
{
    public function show(UserService $service, Request $request)
    {
        abort_unless(
            $service->user_id === $request->user()->id
                && $service->service_type === 'hosting'
                && $service->service_order_item_id,
            404
        );

        $account = HostingAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('service_order_item_id', $service->service_order_item_id)
            ->with(['package:id,name', 'server:id,name,hostname'])
            ->firstOrFail();

        $cpanelUrl = $this->cpanelUrl($account->server?->hostname);

        return view('user.services.hosting-management', [
            'service' => $service,
            'account' => $account,
            'cpanelUrl' => $cpanelUrl,
            'supportEmail' => config('services.support_email'),
        ]);
    }

    private function cpanelUrl(?string $hostname): ?string
    {
        $hostname = trim((string) $hostname);
        if ($hostname === '') {
            return null;
        }

        $parts = parse_url(str_contains($hostname, '://') ? $hostname : 'https://'.$hostname);
        $host = $parts['host'] ?? null;
        if (! is_string($host)
            || (! filter_var($host, FILTER_VALIDATE_IP)
                && ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            return null;
        }

        return 'https://'.$host.':2083';
    }
}
