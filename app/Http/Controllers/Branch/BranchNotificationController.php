<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Services\BranchApprovalNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchNotificationController extends Controller
{
    public function open(Request $request, int $notification, BranchApprovalNotificationService $notifications): RedirectResponse
    {
        $resolved = $notifications->resolveForKetua($request->user(), $notification);
        $resolved['notification']->forceFill(['read_at' => now()])->save();

        return redirect()->route('branch.events.show', $resolved['event']);
    }

    public function markRead(Request $request, int $notification, BranchApprovalNotificationService $notifications): RedirectResponse
    {
        $resolved = $notifications->resolveForKetua($request->user(), $notification);
        $resolved['notification']->forceFill(['read_at' => now()])->save();

        return back()->with('status', 'Notification marked as read.');
    }
}
