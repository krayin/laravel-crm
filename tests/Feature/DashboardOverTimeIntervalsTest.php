<?php

use Carbon\Carbon;
use Webkul\Admin\Helpers\Reporting\Lead;

/**
 * Builds the over-time chart buckets for a range, without the constructor's database lookups.
 */
function overTimeIntervalKeys(string $start, string $end, string $period): array
{
    $reflection = new ReflectionClass(Lead::class);

    $intervals = $reflection->getMethod('generateTimeIntervals')->invoke(
        $reflection->newInstanceWithoutConstructor(),
        Carbon::parse($start)->startOfDay(),
        Carbon::parse($end)->endOfDay(),
        $period
    );

    return array_column($intervals, 'key');
}

it('keeps the last month when the range ends earlier in the month than it starts', function () {
    expect(overTimeIntervalKeys('2026-01-20', '2026-08-10', 'month'))->toBe([
        '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08',
    ]);
});

it('does not skip a shorter month when the range starts on the 31st', function () {
    expect(overTimeIntervalKeys('2026-03-31', '2026-12-31', 'month'))->toBe([
        '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12',
    ]);
});

it('keeps the last year when the range ends earlier in the year than it starts', function () {
    expect(overTimeIntervalKeys('2020-06-01', '2026-03-01', 'year'))->toBe([
        '2020', '2021', '2022', '2023', '2024', '2025', '2026',
    ]);
});

it('still creates one bucket per day', function () {
    expect(overTimeIntervalKeys('2026-02-27', '2026-03-02', 'day'))->toBe([
        '2026-02-27', '2026-02-28', '2026-03-01', '2026-03-02',
    ]);
});
