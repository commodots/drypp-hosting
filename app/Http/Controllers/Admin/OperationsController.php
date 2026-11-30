<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminNotification;
use App\Models\AdminRefundRequest;
use App\Models\AdminSupportNote;
use App\Models\AdminSupportTicket;
use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\HostingAccount;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\UserService;
use App\Services\Domain\DomainRegistrationService;
use Illuminate\Http\Request;
use Throwable;

class OperationsController extends Controller
{
    public function customers(Request $request)
    {
        $customers = User::query()
            ->where('role', 'user')
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where(function ($query) use ($term): void {
                    $query->where('email', 'like', '%'.$term.'%')
                        ->orWhere('name', 'like', '%'.$term.'%');
                });
            })
            ->with(['subscription.package'])
            ->withCount('userServices')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.operations.customers', [
            'customers' => $customers,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function domains(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $domains = UserService::query()
            ->with([
                'user:id,name,email',
                'order:id,order_number,payment_reference,status',
                'domainRegistration.renewals',
                'orderItem.domainRenewal',
            ])
            ->where('service_type', 'domain')
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->where('identifier', 'like', '%'.$term.'%')
                        ->orWhere('name', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                        ->orWhereHas('order', fn ($order) => $order->where('payment_reference', 'like', '%'.$term.'%')
                            ->orWhere('order_number', 'like', '%'.$term.'%'));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();
        $registrations = DomainRegistration::query()
            ->with([
                'user:id,name,email',
                'orderItem:id,service_order_id,domain_name,fulfillment_status',
                'orderItem.order:id,order_number,payment_reference,status',
            ])
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->whereHas('orderItem', fn ($item) => $item->where('domain_name', 'like', '%'.$term.'%')
                        ->orWhere('id', 'like', '%'.$term.'%'))
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                        ->orWhereHas('orderItem.order', fn ($order) => $order->where('order_number', 'like', '%'.$term.'%')
                            ->orWhere('payment_reference', 'like', '%'.$term.'%'));
                });
            })
            ->latest()
            ->paginate(20, ['*'], 'registrations_page')
            ->withQueryString();

        return view('admin.operations.domains', [
            'domains' => $domains,
            'registrations' => $registrations,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function reconcileDomainRegistration(
        Request $request,
        DomainRegistration $registration,
        DomainRegistrationService $registrations
    ) {
        abort_unless(
            in_array($registration->status, ['unknown', 'registration_failed', 'registered'], true),
            409,
            'Only unknown, failed, or registered domain records can be reconciled.'
        );

        try {
            $registrations->reconcile($registration->id);
        } catch (Throwable $exception) {
            report($exception);
            AdminActivity::record(
                $request->user(),
                $request,
                'domain.registration.reconcile',
                'domain_registration',
                $registration->id,
                'failed',
                ['exception' => class_basename($exception)]
            );

            return back()->withErrors(['domain_registration' => 'Domain reconciliation failed. Check application logs for details.']);
        }

        $registration->refresh();
        AdminActivity::record(
            $request->user(),
            $request,
            'domain.registration.reconcile',
            'domain_registration',
            $registration->id,
            'success',
            ['status' => $registration->status]
        );

        return back()->with('status', 'Registrar state reconciliation completed. No new registration was submitted.');
    }

    public function hostingAccounts(Request $request)
    {
        $accounts = HostingAccount::query()
            ->with(['user:id,name,email', 'package:id,name', 'server:id,name,provider', 'order:id,order_number,payment_reference,status'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where(function ($query) use ($term): void {
                    $query->where('domain_name', 'like', '%'.$term.'%')
                        ->orWhere('cpanel_username', 'like', '%'.$term.'%')
                        ->orWhere('external_account_id', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                        ->orWhereHas('order', fn ($order) => $order->where('payment_reference', 'like', '%'.$term.'%')
                            ->orWhere('order_number', 'like', '%'.$term.'%'));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.operations.hosting-accounts', [
            'accounts' => $accounts,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function orders(Request $request)
    {
        $orders = ServiceOrder::query()
            ->with(['user:id,name,email', 'items.hostingPackage', 'items.domainRegistration', 'items.domainRenewal', 'paymentTransactions'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where(function ($query) use ($term): void {
                    $query->where('order_number', 'like', '%'.$term.'%')
                        ->orWhere('payment_reference', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                        ->orWhereHas('paymentTransactions', fn ($transaction) => $transaction->where('reference', 'like', '%'.$term.'%'));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.operations.orders', [
            'orders' => $orders,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function orderDetails(ServiceOrder $order)
    {
        $order->load([
            'user',
            'items.hostingPackage',
            'items.domainRegistration',
            'items.domainRenewal',
            'paymentTransactions',
        ]);
        $services = UserService::query()
            ->where('service_order_id', $order->id)
            ->with(['orderItem', 'domainRegistration', 'hostingAccount'])
            ->get();
        $notes = AdminSupportNote::query()
            ->where('service_order_id', $order->id)
            ->with('admin:id,name')
            ->latest()
            ->get();
        $tickets = AdminSupportTicket::query()
            ->where('service_order_id', $order->id)
            ->with('user:id,name,email')
            ->latest()
            ->get();
        $refundRequests = AdminRefundRequest::query()
            ->where('service_order_id', $order->id)
            ->with('requester:id,name')
            ->latest()
            ->get();

        return view('admin.operations.order-details', compact(
            'order',
            'services',
            'notes',
            'tickets',
            'refundRequests'
        ));
    }

    public function provisioningQueue()
    {
        $accounts = HostingAccount::query()
            ->with(['user:id,name,email', 'package:id,name', 'server:id,name', 'order:id,order_number,status'])
            ->whereIn('status', ['pending_provisioning', 'provisioning_failed'])
            ->orderByRaw("CASE WHEN status = 'provisioning_failed' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(20);

        return view('admin.operations.provisioning', compact('accounts'));
    }

    public function supportAndRenewals()
    {
        $supportItems = UserService::query()
            ->with(['user:id,name,email', 'order:id,order_number,status'])
            ->whereIn('status', ['pending_registration', 'pending_fulfillment', 'provisioning_failed'])
            ->latest()
            ->paginate(15, ['*'], 'support_page');

        $renewals = UserService::query()
            ->with(['user:id,name,email', 'order:id,order_number,status'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDays(30))
            ->orderBy('expires_at')
            ->paginate(15, ['*'], 'renewals_page');
        $domainRenewals = DomainRenewal::query()
            ->with([
                'user:id,name,email',
                'domainRegistration:id,service_order_item_id,status,expires_at',
                'orderItem:id,service_order_id,domain_name,line_total,currency',
                'orderItem.order:id,order_number,payment_reference,status',
            ])
            ->latest()
            ->paginate(20, ['*'], 'domain_renewals_page');

        return view('admin.operations.support-renewals', compact('supportItems', 'renewals', 'domainRenewals'));
    }

    public function refunds(Request $request)
    {
        $refundRequests = AdminRefundRequest::query()
            ->with(['order.user:id,name,email', 'requester:id,name'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->whereHas('order', fn ($order) => $order->where('order_number', 'like', '%'.$term.'%')
                    ->orWhere('payment_reference', 'like', '%'.$term.'%')
                    ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%')));
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.operations.refunds', [
            'refundRequests' => $refundRequests,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function supportTickets(Request $request)
    {
        $tickets = AdminSupportTicket::query()
            ->with(['user:id,name,email', 'order:id,order_number,payment_reference,status', 'creator:id,name', 'notes.admin:id,name'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where(function ($query) use ($term): void {
                    $query->where('subject', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                        ->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', '%'.$term.'%')
                            ->orWhere('payment_reference', 'like', '%'.$term.'%'));
                });
            })
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();
        $recentNotes = AdminSupportNote::query()->with(['admin:id,name', 'user:id,name,email'])
            ->latest()->take(20)->get();

        return view('admin.operations.support', [
            'tickets' => $tickets,
            'recentNotes' => $recentNotes,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function notifications(Request $request)
    {
        $notifications = AdminNotification::query()
            ->with(['user:id,name,email', 'sender:id,name'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where('recipient_email', 'like', '%'.$term.'%')
                    ->orWhere('subject', 'like', '%'.$term.'%');
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.operations.notifications', [
            'notifications' => $notifications,
            'search' => (string) $request->query('q', ''),
        ]);
    }

    public function activities(Request $request)
    {
        $activities = AdminActivity::query()
            ->with('admin:id,name,email')
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = trim((string) $request->input('q'));
                $query->where('action', 'like', '%'.$term.'%')
                    ->orWhere('subject_type', 'like', '%'.$term.'%')
                    ->orWhere('result', 'like', '%'.$term.'%');
            })
            ->latest()
            ->paginate(40)
            ->withQueryString();

        return view('admin.operations.activities', [
            'activities' => $activities,
            'search' => (string) $request->query('q', ''),
        ]);
    }
}
