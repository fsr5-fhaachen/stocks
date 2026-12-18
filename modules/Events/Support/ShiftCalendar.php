<?php

namespace Modules\Events\Support;

use Carbon\CarbonImmutable;
use Modules\Events\Models\ShiftHelper;

/**
 * The own shifts of a helper as calendar file (.ics, RFC 5545): one entry per shift with a stable
 * UID and the "sequence" of the shift, so a calendar that imports the file again updates the
 * entries. Times in UTC; the address of the helper is never in it.
 */
class ShiftCalendar
{
    public function ics(ShiftHelper $helper): string
    {
        $helper->loadMissing(['plan.event', 'assignments.shift.day']);
        $event = $helper->plan->event;
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'stocks';
        $stamp = $this->time(CarbonImmutable::now());

        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//fsr5-fhaachen//Stocks//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        foreach ($helper->assignments->sortBy(fn ($assignment) => $assignment->shift->startsAt()) as $assignment) {
            $shift = $assignment->shift;
            $lines = [...$lines,
                'BEGIN:VEVENT',
                "UID:shift-{$shift->id}-helper-{$helper->id}@{$host}",
                "SEQUENCE:{$shift->sequence}",
                "DTSTAMP:{$stamp}",
                'DTSTART:'.$this->time($shift->startsAt()),
                'DTEND:'.$this->time($shift->endsAt()),
                'SUMMARY:'.$this->text("{$shift->name} · {$event->name}"),
                ...($shift->is_floater ? ['LOCATION:'.$this->text('Springer')] : ($shift->place ? ['LOCATION:'.$this->text($shift->place)] : [])),
                ...($shift->description ? ['DESCRIPTION:'.$this->text($shift->description)] : []),
                'END:VEVENT',
            ];
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn (string $line) => $this->fold($line), $lines))."\r\n";
    }

    private function time(CarbonImmutable $moment): string
    {
        return $moment->utc()->format('Ymd\THis\Z');
    }

    private function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $value);
    }

    /**
     * Lines longer than 75 octets go on with a space at the start of the next one.
     */
    private function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 75) {
            $cut = 75;
            // never cut inside a character of several bytes
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $parts[] = substr($line, 0, $cut);
            $line = ' '.substr($line, $cut);
        }
        $parts[] = $line;

        return implode("\r\n", $parts);
    }
}
