<?php

namespace Webkul\Admin\Helpers\Reporting;

use Carbon\Carbon;
use Webkul\Quote\Repositories\QuoteRepository;

class Quote extends AbstractReporting
{
    /**
     * Create a helper instance.
     *
     * @return void
     */
    public function __construct(protected QuoteRepository $quoteRepository)
    {
        parent::__construct();
    }

    /**
     * Retrieves total quotes and their progress.
     */
    public function getTotalQuotesProgress(): array
    {
        return [
            'previous' => $previous = $this->getTotalQuotes($this->lastStartDate, $this->lastEndDate),
            'current' => $current = $this->getTotalQuotes($this->startDate, $this->endDate),
            'progress' => $this->getPercentageChange($previous, $current),
        ];
    }

    /**
     * Retrieves total quotes by date
     *
     * @param  Carbon  $startDate
     * @param  Carbon  $endDate
     */
    public function getTotalQuotes($startDate, $endDate): int
    {
        return $this->scopeToAuthorizedUsers(
            $this->quoteRepository->resetModel(), 'quotes.user_id'
        )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
    }
}
