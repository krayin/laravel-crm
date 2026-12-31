<?php

namespace Webkul\Admin\DataGrids\Mail;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Tag\Repositories\TagRepository;

class EmailDataGrid extends DataGrid
{
    /**
     * Default sort column of datagrid.
     *
     * @var ?string
     */
    protected $sortColumn = 'created_at';

    /**
     * Tags of the current page's emails, keyed by email id.
     */
    protected array $emailTags = [];

    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        $queryBuilder = DB::table('emails')
            ->select(
                'emails.id',
                'emails.name',
                'emails.from',
                'emails.subject',
                'emails.reply',
                'emails.is_read',
                'emails.created_at',
                'tags.name as tags',
                DB::raw('COUNT(DISTINCT '.DB::getTablePrefix().'email_attachments.id) as attachments')
            )
            ->leftJoin('email_attachments', 'emails.id', '=', 'email_attachments.email_id')
            ->leftJoin('email_tags', 'emails.id', '=', 'email_tags.email_id')
            ->leftJoin('tags', 'tags.id', '=', 'email_tags.tag_id')
            ->groupBy('emails.id')
            ->where('folders', 'like', '%"'.request()->route('route').'"%')
            ->whereNull('parent_id');

        $userIds = bouncer()->getAuthorizedUserIds();

        if ($userIds !== null) {
            foreach (['leads' => 'lead_id', 'persons' => 'person_id'] as $table => $column) {
                $queryBuilder->whereNotExists(function ($query) use ($table, $column, $userIds) {
                    $query->select(DB::raw(1))
                        ->from($table)
                        ->whereColumn($table.'.id', 'emails.'.$column)
                        ->where(fn ($owner) => $owner
                            ->whereNull($table.'.user_id')
                            ->orWhereNotIn($table.'.user_id', $userIds));
                });
            }
        }

        $this->addFilter('id', 'emails.id');
        $this->addFilter('name', 'emails.name');
        $this->addFilter('is_read', 'emails.is_read');
        $this->addFilter('tags', 'tags.name');
        $this->addFilter('created_at', 'emails.created_at');

        return $queryBuilder;
    }

    /**
     * Batch-load the tags for the whole page before the per-row closures run,
     * so the `tags` column does not query the database once per row.
     */
    protected function formatRecords($records): mixed
    {
        $this->emailTags = DB::table('email_tags')
            ->join('tags', 'tags.id', '=', 'email_tags.tag_id')
            ->whereIn('email_tags.email_id', collect($records)->pluck('id')->all())
            ->get(['email_tags.email_id', 'tags.name', 'tags.color'])
            ->groupBy('email_id')
            ->toArray();

        return parent::formatRecords($records);
    }

    /**
     * Prepare Columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index' => 'attachments',
            'label' => trans('admin::app.mail.index.datagrid.attachments'),
            'type' => 'string',
            'searchable' => false,
            'filterable' => false,
            'sortable' => false,
            'closure' => fn ($row) => $row->attachments ? '<i class="icon-attachment text-2xl"></i>' : '',
        ]);

        $this->addColumn([
            'index' => 'name',
            'label' => trans('admin::app.mail.index.datagrid.from'),
            'type' => 'string',
            'sortable' => true,
            'searchable' => true,
            'filterable' => true,
            'closure' => function ($row) {
                return $row->name
                    ? trim($row->name, '"')
                    : trim($row->from, '"');
            },
        ]);

        $this->addColumn([
            'index' => 'subject',
            'label' => trans('admin::app.mail.index.datagrid.subject'),
            'type' => 'string',
            'sortable' => true,
            'searchable' => true,
            'filterable' => true,
        ]);

        $this->addColumn([
            'index' => 'reply',
            'label' => trans('admin::app.mail.index.datagrid.content'),
            'type' => 'string',
            'sortable' => true,
            'searchable' => true,
            'filterable' => true,
        ]);

        if (request()->route('route') === 'inbox') {
            $this->addColumn([
                'index' => 'is_read',
                'label' => trans('admin::app.mail.index.datagrid.read-status'),
                'type' => 'boolean',
                'visibility' => false,
                'filterable' => true,
                'allow_multiple_values' => false,
                'filterable_options' => [
                    [
                        'label' => trans('admin::app.mail.index.datagrid.read'),
                        'value' => '1',
                    ], [
                        'label' => trans('admin::app.mail.index.datagrid.unread'),
                        'value' => '0',
                    ],
                ],
            ]);
        }

        $this->addColumn([
            'index' => 'tags',
            'label' => trans('admin::app.mail.index.datagrid.tags'),
            'type' => 'string',
            'searchable' => false,
            'sortable' => true,
            'filterable' => true,
            'filterable_type' => 'searchable_dropdown',
            'closure' => fn ($row) => array_map(function ($tag) {
                $tag->name = strip_tags($tag->name);

                return $tag;
            }, $this->emailTags[$row->id] ?? []),
            'filterable_options' => [
                'repository' => TagRepository::class,
                'column' => [
                    'label' => 'name',
                    'value' => 'name',
                ],
            ],
        ]);

        $this->addColumn([
            'index' => 'created_at',
            'label' => trans('admin::app.mail.index.datagrid.date'),
            'type' => 'date',
            'searchable' => true,
            'filterable' => true,
            'filterable_type' => 'date_range',
            'sortable' => true,
            'closure' => function ($row) {
                return Carbon::parse($row->created_at)->isToday()
                    ? Carbon::parse($row->created_at)->format('h:i A')
                    : Carbon::parse($row->created_at)->format('M d');
            },
        ]);
    }

    /**
     * Prepare actions.
     */
    public function prepareActions(): void
    {
        if (bouncer()->hasPermission('mail.view')) {
            $this->addAction([
                'index' => request()->route('route') == 'draft'
                    ? 'edit'
                    : 'view',
                'icon' => request()->route('route') == 'draft'
                    ? 'icon-edit'
                    : 'icon-eye',
                'title' => request()->route('route') == 'draft'
                    ? trans('admin::app.mail.index.datagrid.edit')
                    : trans('admin::app.mail.index.datagrid.view'),
                'method' => 'GET',
                'params' => [
                    'type' => request()->route('route') == 'trash'
                        ? 'delete'
                        : 'trash',
                ],
                'url' => fn ($row) => route('admin.mail.view', [request()->route('route'), $row->id]),
            ]);
        }

        if (bouncer()->hasPermission('mail.delete')) {
            $this->addAction([
                'index' => 'delete',
                'icon' => 'icon-delete',
                'title' => trans('admin::app.mail.index.datagrid.delete'),
                'method' => 'DELETE',
                'params' => [
                    'type' => request()->route('route') == 'trash'
                        ? 'delete'
                        : 'trash',
                ],
                'url' => fn ($row) => route('admin.mail.delete', $row->id),
            ]);
        }
    }

    /**
     * Prepare mass actions.
     */
    public function prepareMassActions(): void
    {
        if (request()->route('route') == 'trash') {
            $this->addMassAction([
                'title' => trans('admin::app.mail.index.datagrid.move-to-inbox'),
                'method' => 'POST',
                'url' => route('admin.mail.mass_update', ['folders' => ['inbox']]),
                'options' => [
                    [
                        'value' => 'trash',
                        'label' => trans('admin::app.mail.index.datagrid.move-to-inbox'),
                    ],
                ],
            ]);
        }

        $this->addMassAction([
            'icon' => 'icon-delete',
            'title' => request()->route('route') == 'trash'
                    ? trans('admin::app.mail.index.datagrid.delete')
                    : trans('admin::app.mail.index.datagrid.move-to-trash'),
            'method' => 'POST',
            'url' => route('admin.mail.mass_delete', [
                'type' => request()->route('route') == 'trash'
                    ? 'delete'
                    : 'trash',
            ]),
        ]);
    }
}
