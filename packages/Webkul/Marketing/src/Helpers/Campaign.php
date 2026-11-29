<?php

namespace Webkul\Marketing\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Marketing\Mail\CampaignMail;
use Webkul\Marketing\Repositories\CampaignRepository;
use Webkul\Marketing\Repositories\EventRepository;

class Campaign
{
    /**
     * Create a new helper instance.
     *
     *
     * @return void
     */
    public function __construct(
        protected EventRepository $eventRepository,
        protected CampaignRepository $campaignRepository,
        protected PersonRepository $personRepository,
    ) {}

    /**
     * Process the email.
     */
    public function process(): void
    {
        /**
         * A campaign is sent on the date of its event only. The campaign's event is nullable and is
         * set to null when the event is deleted, so a campaign without one must not match: it would
         * otherwise go to every person, every day.
         */
        $campaigns = $this->campaignRepository->getModel()
            ->join('marketing_events', 'marketing_campaigns.marketing_event_id', 'marketing_events.id')
            ->leftJoin('email_templates', 'marketing_campaigns.marketing_template_id', 'email_templates.id')
            ->select('marketing_campaigns.*')
            ->where('marketing_campaigns.status', 1)
            ->where('marketing_events.date', Carbon::now()->format('Y-m-d'))
            ->get();

        collect($campaigns)->each(function ($campaign) {
            collect($this->getPersonsEmails())->each(fn ($email) => Mail::queue(new CampaignMail($email, $campaign)));
        });
    }

    /**
     * Get the email address.
     */
    private function getPersonsEmails(): array
    {
        return $this->personRepository->pluck('emails')
            ->flatMap(fn ($emails) => collect($emails)->pluck('value'))
            ->all();
    }
}
