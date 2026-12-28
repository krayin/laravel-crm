<?php

namespace Webkul\Admin\Helpers\Reporting;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;

class Organization extends AbstractReporting
{
    /**
     * Create a helper instance.
     *
     * @return void
     */
    public function __construct(protected OrganizationRepository $organizationRepository)
    {
        parent::__construct();
    }

    /**
     * Retrieves total organizations and their progress.
     */
    public function getTotalOrganizationsProgress(): array
    {
        return [
            'previous' => $previous = $this->getTotalOrganizations($this->lastStartDate, $this->lastEndDate),
            'current' => $current = $this->getTotalOrganizations($this->startDate, $this->endDate),
            'progress' => $this->getPercentageChange($previous, $current),
        ];
    }

    /**
     * Retrieves total organizations by date
     *
     * @param  Carbon  $startDate
     * @param  Carbon  $endDate
     */
    public function getTotalOrganizations($startDate, $endDate): int
    {
        return bouncer()->scopeToAuthorizedUsers($this->organizationRepository->getModel()->newQuery())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();
    }

    /**
     * Gets top customers by revenue.
     *
     * @param  int  $limit
     */
    public function getTopOrganizationsByRevenue($limit = null): Collection
    {
        $tablePrefix = DB::getTablePrefix();

        $items = bouncer()->scopeToAuthorizedUsers($this->organizationRepository->getModel()->newQuery())
            ->leftJoin('persons', 'organizations.id', '=', 'persons.organization_id')
            ->leftJoin('leads', 'persons.id', '=', 'leads.person_id')
            ->when(($owners = bouncer()->getAuthorizedUserIds()) !== null, function ($query) use ($owners) {
                $query->whereIn('persons.user_id', $owners)->whereIn('leads.user_id', $owners);
            })
            ->select('*', 'persons.id as id')
            ->addSelect(DB::raw('SUM('.$tablePrefix.'leads.lead_value) as revenue'))
            ->whereBetween('leads.closed_at', [$this->startDate, $this->endDate])
            ->having(DB::raw('SUM('.$tablePrefix.'leads.lead_value)'), '>', 0)
            ->groupBy('organization_id')
            ->orderBy('revenue', 'DESC')
            ->limit($limit)
            ->get();

        $items = $items->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'revenue' => $item->revenue,
                'formatted_revenue' => core()->formatBasePrice($item->revenue),
            ];
        });

        return $items;
    }
}
