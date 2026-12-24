<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Admin\Helpers\Reporting\Lead;
use Webkul\Lead\Models\Lead as LeadModel;

uses(DatabaseTransactions::class);

it('counts leads from both sides of New Year in the same week', function (string $start, string $end, array $createdAt, string $label) {
    Carbon::setTestNow(Carbon::parse($end)->addDay());

    $pipeline = securityTestPipeline();

    request()->merge(['pipeline_id' => $pipeline->id]);

    $reporting = app(Lead::class)
        ->setStartDate(Carbon::parse($start))
        ->setEndDate(Carbon::parse($end));

    $before = collect($reporting->getTotalLeadsOverTime())->pluck('count', 'label');

    foreach ($createdAt as $date) {
        $lead = LeadModel::create([
            'title' => 'New Year Lead '.$date,
            'user_id' => getDefaultAdmin()->id,
            'lead_value' => 500,
            'lead_pipeline_id' => $pipeline->id,
            'lead_pipeline_stage_id' => $pipeline->stages()->value('id'),
        ]);

        DB::table('leads')->where('id', $lead->id)->update(['created_at' => $date]);
    }

    $after = collect($reporting->getTotalLeadsOverTime())->pluck('count', 'label');

    expect($after)->toHaveKey($label)
        ->and($after[$label] - $before[$label])->toBe(count($createdAt))
        ->and($after->sum() - $before->sum())->toBe(count($createdAt));
})->with([
    '2025 into 2026' => ['2025-10-06', '2026-01-04', ['2025-12-31 12:00:00', '2026-01-02 12:00:00'], 'Week 01, 2026'],
    '2026 into 2027' => ['2026-10-05', '2027-01-10', ['2026-12-31 12:00:00', '2027-01-02 12:00:00'], 'Week 53, 2026'],
]);
