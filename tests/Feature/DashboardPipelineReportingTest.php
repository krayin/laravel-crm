<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Admin\Helpers\Reporting\Lead as LeadReporting;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;

uses(DatabaseTransactions::class);

it('only reports open stages from the selected pipeline and date range', function () {
    $actor = getDefaultAdmin();
    $this->actingAs($actor, 'user');

    foreach (['selected', 'other'] as $name) {
        $pipeline = Pipeline::create(['name' => $name, 'rotten_days' => 30]);
        foreach (['checkout', 'won', 'lost'] as $index => $code) {
            $stage = $pipeline->stages()->create(['name' => $code, 'code' => $code, 'probability' => 50, 'sort_order' => $index + 1]);
            foreach ([now(), now(), now(), now()->subMonth()] as $date) {
                $lead = Lead::create(['title' => 'Reporting fixture', 'user_id' => $actor->id, 'lead_value' => 710,
                    'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stage->id]);
                $lead->forceFill(['created_at' => $date])->save();
            }
        }
        if ($name === 'selected') {
            request()->merge(['pipeline_id' => $pipeline->id, 'start' => now()->subDay()->toDateString(), 'end' => now()->addDay()->toDateString()]);
        }
    }

    $results = app(LeadReporting::class)->getOpenLeadsByStates();
    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('checkout')
        ->and((int) $results->first()->total)->toBe(3);
});
