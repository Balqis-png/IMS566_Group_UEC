<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Str;

class IcsExportService
{
    public function __construct(private EventTimezoneService $timezones) {}

    /**
     * @return array{body: string, filename: string}
     */
    public function export(Event $event): array
    {
        $nowUtc = $this->timezones->nowUtc();
        $description = trim(strip_tags((string) $event->description));
        $eventUrl = route('events.show', $event);
        $description = ($description !== '' ? $description."\n\n" : '').'Event details: '.$eventUrl;
        $lines = [
            'BEGIN:VCALENDAR',
            'PRODID:-//UEC//UiTM Event Calendar//EN',
            'VERSION:2.0',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:uec-event-'.$event->id.'@uitm-event-calendar',
            'DTSTAMP:'.$nowUtc->format('Ymd\\THis\\Z'),
            'DTSTART:'.$this->timezones->toUtc($event->start_datetime)?->format('Ymd\\THis\\Z'),
            'DTEND:'.$this->timezones->toUtc($event->end_datetime)?->format('Ymd\\THis\\Z'),
            'SUMMARY:'.$this->escapeText($event->title),
            'LOCATION:'.$this->escapeText($event->venue),
            'DESCRIPTION:'.$this->escapeText($description),
            'URL:'.$this->escapeText($eventUrl),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return [
            'body' => implode("\r\n", array_map(fn (string $line): string => $this->foldLine($line), $lines))."\r\n",
            'filename' => $this->filename($event),
        ];
    }

    private function escapeText(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            $normalized,
        );
    }

    private function foldLine(string $line): string
    {
        $folded = '';
        $remaining = $line;
        $lineLength = 75;

        while (mb_strlen($remaining, 'UTF-8') > 0) {
            $segment = mb_strcut($remaining, 0, $lineLength, 'UTF-8');
            $folded .= ($folded === '' ? '' : "\r\n ").$segment;
            $remaining = mb_substr($remaining, mb_strlen($segment, 'UTF-8'), null, 'UTF-8');
            $lineLength = 74;
        }

        return $folded;
    }

    private function filename(Event $event): string
    {
        $slug = Str::slug(Str::limit($event->title, 70, ''));

        return 'uec-event-'.$event->id.($slug !== '' ? '-'.$slug : '').'.ics';
    }
}
