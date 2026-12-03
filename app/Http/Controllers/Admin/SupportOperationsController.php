<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAdminNotificationEmail;
use App\Models\AdminActivity;
use App\Models\AdminNotification;
use App\Models\AdminRefundRequest;
use App\Models\AdminSupportNote;
use App\Models\AdminSupportTicket;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\TransactionalNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class SupportOperationsController extends Controller
{
    public function reviewRefundRequest(Request $request, AdminRefundRequest $refundRequest)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected,processed'],
            'provider_reference' => ['nullable', 'string', 'max:180'],
            'resolution_note' => ['required', 'string', 'max:2000'],
        ]);
        $allowedStatuses = match ($refundRequest->status) {
            'pending' => ['approved', 'rejected'],
            'approved' => ['processed', 'rejected'],
            default => [],
        };
        abort_unless(in_array($validated['status'], $allowedStatuses, true), 409, 'This refund request has already been resolved or cannot make that transition.');
        if ($validated['status'] === 'processed' && blank($validated['provider_reference'] ?? null)) {
            return back()->withErrors(['provider_reference' => 'Enter the Paystack refund reference after processing the refund.'])->withInput();
        }

        $refundRequest->update([
            'status' => $validated['status'],
            'provider_reference' => $validated['provider_reference'] ?? null,
            'resolution_note' => $validated['resolution_note'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AdminActivity::record(
            $request->user(),
            $request,
            'refund.request.reviewed',
            'refund_request',
            $refundRequest->id,
            'success',
            ['status' => $validated['status'], 'has_provider_reference' => filled($validated['provider_reference'] ?? null)]
        );

        return back()->with('status', $validated['status'] === 'processed'
            ? 'Refund processing recorded with its provider reference.'
            : 'Refund request review recorded. No payment gateway action was performed.');
    }

    public function storeRefundRequest(Request $request, ServiceOrder $order)
    {
        abort_unless(
            in_array($order->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled', 'refunded'], true)
                && ($order->paid_at || $order->paymentTransactions()->whereNotNull('verified_at')->exists()),
            409,
            'Only verified paid orders can have a refund request.'
        );

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $total = (float) ($order->amount ?? $order->amount_ngn);
        $amount = isset($validated['amount']) ? (float) $validated['amount'] : $total;
        if ($amount > $total) {
            return back()->withErrors(['amount' => 'The requested refund cannot exceed the amount paid.'])->withInput();
        }

        $refundRequest = AdminRefundRequest::create([
            'service_order_id' => $order->id,
            'requested_by' => $request->user()->id,
            'amount_minor' => (int) round($amount * 100),
            'currency' => strtoupper($order->currency ?: 'NGN'),
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);
        AdminActivity::record(
            $request->user(),
            $request,
            'refund.request.created',
            'service_order',
            $order->id,
            'success',
            ['refund_request_id' => $refundRequest->id, 'amount_minor' => $refundRequest->amount_minor]
        );

        return back()->with('status', 'Refund request recorded for manual review. No refund was sent to Paystack.');
    }

    public function storeOrderNote(Request $request, ServiceOrder $order)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $note = AdminSupportNote::create([
            'user_id' => $order->user_id,
            'service_order_id' => $order->id,
            'admin_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);
        AdminActivity::record(
            $request->user(),
            $request,
            'support.note.created',
            'service_order',
            $order->id,
            'success',
            ['note_id' => $note->id]
        );

        return back()->with('status', 'Internal support note added.');
    }

    public function storeTicket(Request $request, TransactionalNotificationService $notifications)
    {
        $validated = $request->validate([
            'customer_email' => ['required', 'email', 'max:255', 'exists:users,email'],
            'order_reference' => ['nullable', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
        ]);
        $customer = User::query()->where('role', 'user')
            ->where('email', $validated['customer_email'])
            ->firstOrFail();
        $order = null;
        if (! empty($validated['order_reference'])) {
            $order = ServiceOrder::query()
                ->where('user_id', $customer->id)
                ->where(function ($query) use ($validated): void {
                    $query->where('order_number', $validated['order_reference'])
                        ->orWhere('payment_reference', $validated['order_reference']);
                })
                ->first();
            if (! $order) {
                return back()->withErrors(['order_reference' => 'That order reference does not belong to this customer.'])->withInput();
            }
        }

        $ticket = AdminSupportTicket::create([
            'user_id' => $customer->id,
            'service_order_id' => $order?->id,
            'subject' => $validated['subject'],
            'description' => $validated['description'],
            'status' => 'open',
            'created_by' => $request->user()->id,
        ]);
        AdminActivity::record(
            $request->user(),
            $request,
            'support.ticket.created',
            'support_ticket',
            $ticket->id,
            'success',
            ['customer_id' => $customer->id, 'service_order_id' => $order?->id]
        );
        $notifications->queue(
            $customer,
            'support-ticket-created:'.$ticket->id,
            'support_ticket_update',
            'Support ticket received: '.$ticket->subject,
            [
                'We received your support request.',
                'Ticket reference: '.$ticket->id,
                'Status: Open',
            ],
            'View My Services',
            route('my-services.index'),
        );

        return back()->with('status', 'Support ticket recorded.');
    }

    public function storeTicketNote(Request $request, AdminSupportTicket $ticket)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $note = AdminSupportNote::create([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'service_order_id' => $ticket->service_order_id,
            'admin_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);
        AdminActivity::record(
            $request->user(),
            $request,
            'support.note.created',
            'support_ticket',
            $ticket->id,
            'success',
            ['note_id' => $note->id]
        );

        return back()->with('status', 'Internal support note added.');
    }

    public function updateTicketStatus(
        Request $request,
        AdminSupportTicket $ticket,
        TransactionalNotificationService $notifications
    )
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved'],
        ]);
        $statusChanged = $ticket->status !== $validated['status'];
        if ($statusChanged) {
            $ticket->update([
                'status' => $validated['status'],
                'resolved_at' => $validated['status'] === 'resolved' ? now() : null,
            ]);
        }
        AdminActivity::record(
            $request->user(),
            $request,
            'support.ticket.status_changed',
            'support_ticket',
            $ticket->id,
            'success',
            ['status' => $validated['status']]
        );
        if ($statusChanged) {
            $ticket->loadMissing('user');
            $notifications->queue(
                $ticket->user,
                'support-ticket-status:'.$ticket->id.':'.$ticket->status.':'.$ticket->updated_at->timestamp,
                'support_ticket_update',
                'Support ticket update: '.$ticket->subject,
                [
                    'Your support ticket status has changed.',
                    'Ticket reference: '.$ticket->id,
                    'Status: '.str_replace('_', ' ', ucfirst($ticket->status)),
                ],
                'View My Services',
                route('my-services.index'),
            );
        }

        return back()->with('status', 'Support ticket status updated.');
    }

    public function sendNotification(Request $request)
    {
        $validated = $request->validate([
            'customer_email' => ['required', 'email', 'max:255', 'exists:users,email'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $customer = User::query()->where('role', 'user')
            ->where('email', $validated['customer_email'])
            ->firstOrFail();
        $notification = AdminNotification::create([
            'user_id' => $customer->id,
            'sent_by' => $request->user()->id,
            'recipient_email' => $customer->email,
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'status' => 'queued',
        ]);

        $emailQueued = true;
        try {
            SendAdminNotificationEmail::dispatch($notification->id)->afterCommit();
        } catch (Throwable $exception) {
            report($exception);
            $notification->update([
                'status' => 'failed',
                'error_code' => 'queue_dispatch_failed',
            ]);
            Log::error('Admin notification email could not be queued.', [
                'notification_id' => $notification->id,
                'exception' => class_basename($exception),
            ]);
            $emailQueued = false;
        }

        AdminActivity::record(
            $request->user(),
            $request,
            'notification.sent',
            'notification',
            $notification->id,
            $emailQueued ? 'success' : 'partial_failure',
            [
                'customer_id' => $customer->id,
                'email_queued' => $emailQueued,
            ]
        );

        if (! $emailQueued) {
            return back()->withErrors([
                'notification' => 'The in-app message is visible to the customer, but its email copy could not be queued.',
            ]);
        }

        return back()->with('status', 'In-app message delivered; email copy queued.');
    }
}
