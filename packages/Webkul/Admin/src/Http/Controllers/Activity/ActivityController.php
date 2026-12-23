<?php

namespace Webkul\Admin\Http\Controllers\Activity;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\Admin\DataGrids\Activity\ActivityDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\MassDestroyRequest;
use Webkul\Admin\Http\Requests\MassUpdateRequest;
use Webkul\Admin\Http\Resources\ActivityResource;
use Webkul\Attribute\Repositories\AttributeRepository;

class ActivityController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ActivityRepository $activityRepository,
        protected FileRepository $fileRepository,
        protected AttributeRepository $attributeRepository,
    ) {}

    /**
     * Resolve the user ids that own or participate in the given activity (owner or participant).
     */
    private function activityOwnerIds($activity): array
    {
        return array_merge(
            [$activity->user_id],
            $activity->participants->pluck('user_id')->filter()->all()
        );
    }

    /**
     * Validate all relationship targets before writing the activity or checking calendars.
     */
    private function validateRelationships(): void
    {
        $userIds = bouncer()->getAuthorizedUserIds();
        $visible = static function (string $table, string $ownerColumn) use ($userIds) {
            $rule = Rule::exists($table, 'id');

            return $userIds === null ? $rule : $rule->whereIn($ownerColumn, $userIds);
        };

        request()->validate([
            'participants' => ['nullable', 'array:users,persons'],
            'participants.users' => ['nullable', 'array'],
            'participants.users.*' => ['bail', 'nullable', 'integer', $visible('users', 'id')],
            'participants.persons' => ['nullable', 'array'],
            'participants.persons.*' => ['bail', 'nullable', 'integer', $visible('persons', 'user_id')],
            'lead_id' => ['bail', 'nullable', 'integer', $visible('leads', 'user_id')],
            'person_id' => ['bail', 'nullable', 'integer', $visible('persons', 'user_id')],
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        return view('admin::activities.index');
    }

    /**
     * Returns a listing of the resource.
     */
    public function get(): JsonResponse
    {
        if (! request()->has('view_type')) {
            return datagrid(ActivityDataGrid::class)->process();
        }

        $startDate = request()->get('startDate')
            ? Carbon::createFromTimeString(request()->get('startDate').' 00:00:01')
            : Carbon::now()->startOfWeek()->format('Y-m-d H:i:s');

        $endDate = request()->get('endDate')
            ? Carbon::createFromTimeString(request()->get('endDate').' 23:59:59')
            : Carbon::now()->endOfWeek()->format('Y-m-d H:i:s');

        $activities = $this->activityRepository->getActivities([$startDate, $endDate])->toArray();

        return response()->json([
            'activities' => $activities,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $this->validate(request(), [
            'type' => 'required',
            'comment' => 'required_if:type,note',
            'schedule_from' => 'required_unless:type,note,file',
            'schedule_to' => 'required_unless:type,note,file',
            'file' => 'nullable|required_if:type,file|file',
        ]);

        $this->validateRelationships();

        if (request('type') === 'meeting') {
            /**
             * Check if meeting is overlapping with other meetings.
             */
            $isOverlapping = $this->activityRepository->isDurationOverlapping(
                request()->input('schedule_from'),
                request()->input('schedule_to'),
                request()->input('participants'),
                request()->input('id')
            );

            if ($isOverlapping) {
                if (request()->ajax()) {
                    return response()->json([
                        'message' => trans('admin::app.activities.overlapping-error'),
                    ], 400);
                }

                session()->flash('success', trans('admin::app.activities.overlapping-error'));

                return redirect()->back();
            }
        }

        $activity = DB::transaction(function () {
            Event::dispatch('activity.create.before');

            $activity = $this->activityRepository->create(array_merge(request()->all(), [
                'is_done' => request('type') == 'note' ? 1 : 0,
                'user_id' => auth()->guard('user')->user()->id,
            ]));

            Event::dispatch('activity.create.after', $activity);

            return $activity;
        });

        if (request()->ajax()) {
            return response()->json([
                'data' => new ActivityResource($activity),
                'message' => trans('admin::app.activities.create-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.create-success'));

        return redirect()->back();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        $activity = $this->activityRepository->findOrFail($id);

        $this->preventUnauthorizedAccess($this->activityOwnerIds($activity));

        $leadId = old('lead_id') ?? optional($activity->leads()->first())->id;

        $lookUpEntityData = $this->attributeRepository->getLookUpEntity('leads', $leadId)?->only(['id', 'name']);

        return view('admin::activities.edit', compact('activity', 'lookUpEntityData'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update($id): RedirectResponse|JsonResponse
    {
        $this->preventUnauthorizedAccess($this->activityOwnerIds($this->activityRepository->findOrFail($id)));

        $this->validateRelationships();

        $activity = DB::transaction(function () use ($id) {
            Event::dispatch('activity.update.before', $id);

            $data = request()->except('user_id');

            $activity = $this->activityRepository->update($data, $id);

            /**
             * We will not use `empty` directly here because `lead_id` can be a blank string
             * from the activity form. However, on the activity view page, we are only updating the
             * `is_done` field, so `lead_id` will not be present in that case.
             */
            if (array_key_exists('lead_id', $data)) {
                $activity->leads()->sync(
                    ! empty($data['lead_id'])
                        ? [$data['lead_id']]
                        : []
                );
            }

            Event::dispatch('activity.update.after', $activity);

            return $activity;
        });

        if (request()->ajax()) {
            return response()->json([
                'data' => new ActivityResource($activity),
                'message' => trans('admin::app.activities.update-success'),
            ]);
        }

        session()->flash('success', trans('admin::app.activities.update-success'));

        return redirect()->route('admin.activities.index');
    }

    /**
     * Mass Update the specified resources.
     */
    public function massUpdate(MassUpdateRequest $massUpdateRequest): JsonResponse
    {
        $massUpdateRequest->validate([
            'lead_id' => 'prohibited',
            'person_id' => 'prohibited',
            'product_id' => 'prohibited',
            'warehouse_id' => 'prohibited',
        ]);

        $activities = $this->filterAuthorizedRecords(
            $this->activityRepository->findWhereIn('id', $massUpdateRequest->input('indices')),
            fn ($activity) => $this->activityOwnerIds($activity)
        );

        foreach ($activities as $activity) {
            Event::dispatch('activity.update.before', $activity->id);

            $activity = $this->activityRepository->update([
                'is_done' => $massUpdateRequest->input('value'),
            ], $activity->id);

            Event::dispatch('activity.update.after', $activity);
        }

        return response()->json([
            'message' => trans('admin::app.activities.mass-update-success'),
        ]);
    }

    /**
     * Download file from storage.
     */
    public function download(int $id): StreamedResponse
    {
        $file = $this->fileRepository->findOrFail($id);

        $this->preventUnauthorizedAccess($this->activityOwnerIds($file->activity));

        try {
            return Storage::disk(FileRepository::DISK)->download($file->path, null, [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Exception $exception) {
            abort(404);
        }
    }

    /*
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $activity = $this->activityRepository->findOrFail($id);

        $this->preventUnauthorizedAccess($this->activityOwnerIds($activity));

        try {
            Event::dispatch('activity.delete.before', $id);

            $activity?->delete($id);

            Event::dispatch('activity.delete.after', $id);

            return response()->json([
                'message' => trans('admin::app.activities.destroy-success'),
            ], 200);
        } catch (\Exception $exception) {
            return response()->json([
                'message' => trans('admin::app.activities.destroy-failed'),
            ], 400);
        }
    }

    /**
     * Mass Delete the specified resources.
     */
    public function massDestroy(MassDestroyRequest $massDestroyRequest): JsonResponse
    {
        $activities = $this->filterAuthorizedRecords(
            $this->activityRepository->findWhereIn('id', $massDestroyRequest->input('indices')),
            fn ($activity) => $this->activityOwnerIds($activity)
        );

        try {
            foreach ($activities as $activity) {
                Event::dispatch('activity.delete.before', $activity->id);

                $this->activityRepository->delete($activity->id);

                Event::dispatch('activity.delete.after', $activity->id);
            }

            return response()->json([
                'message' => trans('admin::app.activities.mass-destroy-success'),
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'message' => trans('admin::app.activities.mass-delete-failed'),
            ], 400);
        }
    }
}
