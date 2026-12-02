<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\TransactionalNotification;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $messages = AdminNotification::query()
            ->where('user_id', $userId)
            ->where('status', 'sent')
            ->with('sender:id,name')
            ->latest('sent_at')
            ->paginate(10, ['*'], 'messages_page')
            ->withQueryString();
        $serviceUpdates = TransactionalNotification::query()
            ->where('user_id', $userId)
            ->where('status', 'sent')
            ->latest('sent_at')
            ->paginate(10, ['*'], 'updates_page')
            ->withQueryString();

        return view('user.notifications.index', compact('messages', 'serviceUpdates'));
    }
}
