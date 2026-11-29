<?php

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Webkul\Contact\Models\Person;
use Webkul\EmailTemplate\Models\EmailTemplate;
use Webkul\Marketing\Helpers\Campaign as CampaignHelper;
use Webkul\Marketing\Mail\CampaignMail;
use Webkul\Marketing\Models\Campaign;
use Webkul\Marketing\Models\Event;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Mail::fake();

    Person::query()->forceCreate([
        'name' => 'Campaign Recipient',
        'emails' => [['value' => 'campaign-recipient@example.invalid', 'label' => 'work']],
    ]);

    $this->template = EmailTemplate::create([
        'name' => 'Campaign Template',
        'subject' => 'Campaign Subject',
        'content' => '<p>Campaign body</p>',
    ]);
});

/**
 * An active campaign for the given event; `type` and `mail_to` are required columns that are not
 * mass assignable.
 */
function marketingCampaignFor(?Event $event, EmailTemplate $template): Campaign
{
    return Campaign::query()->forceCreate([
        'name' => 'Campaign',
        'subject' => 'Campaign Subject',
        'status' => 1,
        'type' => 'email',
        'mail_to' => 'persons',
        'marketing_template_id' => $template->id,
        'marketing_event_id' => $event?->id,
    ]);
}

it('sends a campaign whose event is today', function () {
    $event = Event::create([
        'name' => 'Today Event',
        'description' => 'Today Event',
        'date' => Carbon::now()->format('Y-m-d'),
    ]);

    $campaign = marketingCampaignFor($event, $this->template);

    app(CampaignHelper::class)->process();

    Mail::assertQueued(CampaignMail::class, fn ($mail) => $mail->campaign->is($campaign)
        && $mail->email === 'campaign-recipient@example.invalid');
});

it('does not send a campaign whose event has been deleted', function () {
    $event = Event::create([
        'name' => 'Deleted Event',
        'description' => 'Deleted Event',
        'date' => Carbon::now()->addWeek()->format('Y-m-d'),
    ]);

    $campaign = marketingCampaignFor($event, $this->template);

    $event->delete();

    expect($campaign->refresh()->marketing_event_id)->toBeNull();

    app(CampaignHelper::class)->process();

    Mail::assertNotQueued(CampaignMail::class);
});

it('does not send a campaign that has no event', function () {
    marketingCampaignFor(null, $this->template);

    app(CampaignHelper::class)->process();

    Mail::assertNotQueued(CampaignMail::class);
});
