<?php

namespace App\Http\Controllers;

use App\Services\GoogleCalendarIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class GoogleCalendarConnectionController extends Controller
{
    public function redirect(Request $request, GoogleCalendarIntegrationService $googleCalendar): RedirectResponse
    {
        return $googleCalendar->redirect($request->user());
    }

    public function callback(Request $request, GoogleCalendarIntegrationService $googleCalendar): RedirectResponse
    {
        if ($request->query('error') !== null) {
            return redirect()->route('calendar.index')->with('calendar_error', 'Google Calendar access was not granted. UEC remains available without it.');
        }

        try {
            if (! $googleCalendar->completeConnection($request->user())) {
                return redirect()->route('calendar.index')->with('calendar_error', 'Connect the same verified Google account you use for UiTM sign-in.');
            }
        } catch (Throwable) {
            return redirect()->route('calendar.index')->with('calendar_error', 'Google Calendar could not be connected. Please try again.');
        }

        return redirect()->route('calendar.index')->with('status', 'Google Calendar is connected. You can now sync selected events.');
    }

    public function sync(Request $request, string $id, GoogleCalendarIntegrationService $googleCalendar): RedirectResponse
    {
        $result = $googleCalendar->syncEvent($request->user(), (int) $id);

        return redirect()->route('calendar.index')->with(
            $result['success'] ? 'status' : 'calendar_error',
            $result['message'],
        );
    }

    public function disconnect(Request $request, GoogleCalendarIntegrationService $googleCalendar): RedirectResponse
    {
        $revoked = $googleCalendar->disconnect($request->user());

        if (! $revoked) {
            return redirect()->route('calendar.index')->with('calendar_error', 'The connection was removed from UEC, but Google could not confirm access revocation. Review access in your Google Account security settings. Previously saved calendar events remain in Google Calendar.');
        }

        return redirect()->route('calendar.index')->with('status', 'Google Calendar was disconnected from UEC. Previously saved calendar events remain in Google Calendar.');
    }
}
