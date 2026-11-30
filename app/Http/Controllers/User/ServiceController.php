<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserService;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $services = UserService::query()
            ->where('user_id', $userId)
            ->with([
                'order' => fn ($query) => $query
                    ->where('user_id', $userId)
                    ->select('id', 'user_id', 'order_number', 'status', 'currency', 'amount', 'created_at', 'paid_at', 'payment_reference'),
                'order.paymentTransactions' => fn ($query) => $query
                    ->select('id', 'service_order_id', 'reference', 'status', 'verified_at')
                    ->orderByDesc('id'),
                'orderItem' => fn ($query) => $query
                    ->select('id', 'service_order_id', 'item_type', 'line_total', 'currency', 'hosting_package_id'),
                'orderItem.hostingPackage:id,name',
                'domainRegistration' => fn ($query) => $query
                    ->where('user_id', $userId)
                    ->select('id', 'service_order_item_id', 'user_id', 'status', 'last_error_message', 'registered_at', 'expires_at'),
                'domainRegistration.renewals' => fn ($query) => $query
                    ->where('user_id', $userId)
                    ->select('id', 'domain_registration_id', 'service_order_item_id', 'user_id', 'status', 'old_expires_at', 'new_expires_at', 'created_at')
                    ->orderByDesc('id'),
                'domainRegistration.renewals.orderItem' => fn ($query) => $query
                    ->select('id', 'service_order_id', 'line_total', 'currency'),
                'domainRegistration.renewals.orderItem.order' => fn ($query) => $query
                    ->where('user_id', $userId)
                    ->select('id', 'user_id', 'order_number', 'status', 'currency', 'amount', 'created_at', 'paid_at', 'payment_reference'),
                'domainRegistration.renewals.orderItem.order.paymentTransactions' => fn ($query) => $query
                    ->select('id', 'service_order_id', 'reference', 'status', 'verified_at')
                    ->orderByDesc('id'),
                'hostingAccount' => fn ($query) => $query
                    ->where('user_id', $userId)
                    ->whereNotNull('service_order_item_id')
                    ->select('id', 'user_id', 'service_order_item_id', 'hosting_package_id', 'hosting_server_id', 'domain_name', 'cpanel_username', 'status', 'expires_at', 'provider_metadata'),
                'hostingAccount.package:id,name',
                'hostingAccount.server:id,name,hostname',
            ])
            ->latest()
            ->paginate(15);

        $counts = UserService::query()
            ->where('user_id', $userId)
            ->selectRaw("service_type, COUNT(*) as total")
            ->groupBy('service_type')
            ->pluck('total', 'service_type');

        return view('user.services.index', compact('services', 'counts'))
            ->with('supportEmail', config('services.support_email'));
    }
}
