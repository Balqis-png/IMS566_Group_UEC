<?php

namespace App\Http\Controllers;

use App\Services\EventCalendarService;
use App\Services\EventDiscoveryService;
use App\Services\EventRegistrationService;
use App\Services\EventTimezoneService;
use App\Services\GoogleCalendarIntegrationService;
use App\Services\IcsExportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class CalendarController extends Controller
{
    public function index(
        Request $request,
        EventCalendarService $calendar,
        EventDiscoveryService $discovery,
        EventRegistrationService $eligibility,
        GoogleCalendarIntegrationService $googleCalendar,
    ): Response {
        $viewer = $request->user();
        $participantEligible = $eligibility->participantTypeFor($viewer) !== null;
        $connection = $participantEligible ? $googleCalendar->connectionFor($viewer) : null;

        return $this->privateResponse(view('calendar.index', [
            'states' => $calendar->statesFor($viewer),
            'categories' => $calendar->categoriesFor($viewer),
            'allowedVisibilities' => $discovery->allowedVisibilityValues($viewer),
            'connection' => $connection,
            'canConnectGoogleCalendar' => $participantEligible && $googleCalendar->oauthConfigured(),
            'calendarNow' => $this->calendarWallClockNow(),
        ]));
    }

    public function events(
        Request $request,
        EventCalendarService $calendar,
        EventDiscoveryService $discovery,
        EventRegistrationService $eligibility,
        GoogleCalendarIntegrationService $googleCalendar,
    ): JsonResponse {
        $viewer = $request->user();
        $states = $calendar->statesFor($viewer);
        $categories = $calendar->categoriesFor($viewer);
        $allowedVisibilities = $discovery->allowedVisibilityValues($viewer);
        $validator = Validator::make($request->query(), [
            'start' => ['required', 'string', 'max:64'],
            'end' => ['required', 'string', 'max:64'],
            'state' => ['nullable', 'string', Rule::in($states->pluck('code')->all())],
            'category' => ['nullable', 'string', Rule::in($categories->pluck('slug')->all())],
            'visibility' => ['nullable', 'string', Rule::in($allowedVisibilities)],
        ]);

        if ($validator->fails()) {
            return $this->privateJson(['message' => 'The requested calendar range or filters are invalid.'], 422);
        }

        $filters = $validator->validated();

        try {
            $rangeStartUtc = $this->parseCalendarDate($filters['start']);
            $rangeEndUtc = $this->parseCalendarDate($filters['end']);
        } catch (Throwable) {
            return $this->privateJson(['message' => 'The requested calendar range is invalid.'], 422);
        }

        if (! $rangeEndUtc->greaterThan($rangeStartUtc)
            || $rangeEndUtc->greaterThan($rangeStartUtc->addDays(93))) {
            return $this->privateJson(['message' => 'Choose a calendar range of 93 days or less.'], 422);
        }

        $canSync = $eligibility->participantTypeFor($viewer) !== null
            && $googleCalendar->connectionFor($viewer)?->is_sync_enabled === true;

        return $this->privateJson($calendar->eventsFor(
            $viewer,
            $filters,
            $rangeStartUtc,
            $rangeEndUtc,
            $canSync,
        )->all());
    }

    public function exportIcs(
        Request $request,
        string $id,
        EventDiscoveryService $discovery,
        IcsExportService $ics,
    ): Response {
        $event = $discovery->queryFor($request->user())->whereKey($id)->firstOrFail();
        $export = $ics->export($event);

        return response($export['body'])
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.$export['filename'].'"')
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function parseCalendarDate(string $value): CarbonImmutable
    {
        if (preg_match('/\\A(\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2})(?:\\.\\d+)?(?:Z|[+-]\\d{2}:\\d{2})?\\z/i', $value, $matches) !== 1) {
            throw new \InvalidArgumentException('The calendar range date is invalid.');
        }

        $wallClock = CarbonImmutable::createFromFormat(
            '!Y-m-d\\TH:i:s',
            $matches[1],
            EventTimezoneService::USER_TIMEZONE,
        );

        $parseErrors = CarbonImmutable::getLastErrors();

        if (! $wallClock instanceof CarbonImmutable
            || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
            throw new \InvalidArgumentException('The calendar range date is invalid.');
        }

        return $wallClock->setTimezone(EventTimezoneService::STORAGE_TIMEZONE);
    }

    private function calendarWallClockNow(): string
    {
        return CarbonImmutable::now(EventTimezoneService::USER_TIMEZONE)->format('Y-m-d\\TH:i:s');
    }

    private function privateResponse(Response|View $response): Response
    {
        return response($response)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Vary', 'Cookie');
    }

    private function privateJson(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Vary', 'Cookie');
    }
}
