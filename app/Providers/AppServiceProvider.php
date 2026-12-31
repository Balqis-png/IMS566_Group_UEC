<?php

namespace App\Providers;

use App\Models\Notification;
use App\Services\BranchApprovalNotificationService;
use Illuminate\Contracts\View\View as ViewInstance;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(BranchApprovalNotificationService $notifications): void
    {
        View::composer('layouts.public', function (ViewInstance $view) use ($notifications): void {
            $ketua = auth()->user();
            $isAuthorizedKetua = $ketua !== null && $notifications->canReceiveApprovalNotifications($ketua);
            $approvalNotifications = $isAuthorizedKetua ? $notifications->forKetua($ketua) : collect();
            $unreadNotifications = $approvalNotifications->whereNull('read_at')->values();
            $toastNotification = null;
            $toastNotificationCount = 0;

            if ($isAuthorizedKetua && request()->routeIs('branch.dashboard') && $unreadNotifications->isNotEmpty()) {
                $sessionKey = 'uec.approval_toast_seen.'.$ketua->getKey();
                $seenNotificationIds = array_map('intval', (array) session()->get($sessionKey, []));
                $newNotifications = $unreadNotifications
                    ->reject(fn (Notification $notification): bool => in_array((int) $notification->id, $seenNotificationIds, true))
                    ->values();

                if ($newNotifications->isNotEmpty()) {
                    $toastNotification = $newNotifications->first();
                    $toastNotificationCount = $newNotifications->count();
                    session()->put($sessionKey, array_values(array_unique([
                        ...$seenNotificationIds,
                        ...$newNotifications->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                    ])));
                }
            }

            $view->with([
                'headerCanReceiveApprovalNotifications' => $isAuthorizedKetua,
                'headerApprovalNotifications' => $approvalNotifications,
                'headerUnreadApprovalCount' => $unreadNotifications->count(),
                'headerApprovalToast' => $toastNotification,
                'headerApprovalToastCount' => $toastNotificationCount,
            ]);
        });
    }
}
