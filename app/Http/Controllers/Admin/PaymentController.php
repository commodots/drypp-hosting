<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\User;
use App\Models\Package;
use App\Models\PaymentTransaction;
use App\Models\ServiceOrder;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $term = trim((string) $request->query('q', ''));

        return view('admin.payments.index', [
            // Load users with their subscription and the package inside it
            'users' => User::where('role', 'user')->with('subscription.package')->paginate(10),
            'packages' => Package::all(),
            'gatewayStatus' => config('services.paystack.secret_key') ? 'Configured' : 'Not configured',
            'serviceOrders' => ServiceOrder::with(['user', 'items', 'paymentTransactions'])
                ->when($term !== '', function ($query) use ($term): void {
                    $query->where(function ($query) use ($term): void {
                        $query->where('order_number', 'like', '%'.$term.'%')
                            ->orWhere('payment_reference', 'like', '%'.$term.'%')
                            ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%'))
                            ->orWhereHas('paymentTransactions', fn ($transaction) => $transaction->where('reference', 'like', '%'.$term.'%'));
                    });
                })
                ->latest()
                ->paginate(15, ['*'], 'orders_page')
                ->withQueryString(),
            'paymentTransactions' => PaymentTransaction::query()
                ->with(['order.user'])
                ->when($term !== '', function ($query) use ($term): void {
                    $query->where('reference', 'like', '%'.$term.'%')
                        ->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', '%'.$term.'%')
                            ->orWhere('payment_reference', 'like', '%'.$term.'%')
                            ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.$term.'%')));
                })
                ->latest()
                ->paginate(20, ['*'], 'transactions_page')
                ->withQueryString(),
            'search' => $term,
        ]);
    }

    public function override(Request $request, User $user)
    {
        $request->validate([
            'package_id' => 'required|exists:packages,id',
        ]);

        //Subscription Overrides
        $user->subscription()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'package_id' => $request->package_id,
                'status' => 'active',
                'emails_used' => 0,
                'expires_at' => now()->addMonth(), // Standard 30-day manual grant
            ]
        );
        AdminActivity::record(
            $request->user(),
            $request,
            'subscription.manual_override',
            'user',
            $user->id,
            'success',
            ['package_id' => (int) $request->package_id]
        );

        return back()->with('success', "Access granted to {$user->name} successfully.");
    }
}