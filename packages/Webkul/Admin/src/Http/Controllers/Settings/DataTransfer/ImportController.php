<?php

namespace Webkul\Admin\Http\Controllers\Settings\DataTransfer;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\DataGrids\Settings\DataTransfer\ImportDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Models\Import as ImportModel;
use Webkul\DataTransfer\Repositories\ImportRepository;

class ImportController extends Controller
{
    /**
     * Extensions an import file may be uploaded and stored with.
     */
    protected const ALLOWED_EXTENSIONS = ['csv', 'xls', 'xlsx'];

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ImportRepository $importRepository,
        protected Import $importHelper,
        protected AttributeRepository $attributeRepository
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return datagrid(ImportDataGrid::class)->process();
        }

        return view('admin::settings.data-transfer.imports.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('admin::settings.data-transfer.imports.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse
    {
        $importers = array_keys(config('importers'));

        $this->validate(request(), [
            'type' => 'required|in:'.implode(',', $importers),
            'action' => 'required|in:'.Import::ACTION_APPEND.','.Import::ACTION_DELETE,
            'validation_strategy' => 'required|in:'.Import::VALIDATION_STRATEGY_STOP_ON_ERROR.','.Import::VALIDATION_STRATEGY_SKIP_ERRORS,
            'allowed_errors' => 'required|integer|min:0',
            'field_separator' => 'required',
            'file' => 'required|'.$this->importFileRules(),
        ]);

        Event::dispatch('data_transfer.imports.create.before');

        $data = request()->only([
            'type',
            'action',
            'process_in_queue',
            'validation_strategy',
            'validation_strategy',
            'allowed_errors',
            'field_separator',
        ]);

        /**
         * Cast the toggle to a real boolean. The switch submits its value even when off (as `false`,
         * `"0"` or `""`), so relying on the key's presence stored `process_in_queue = 1` for every
         * import — which then fails to run on the default `sync` queue (issue #2629).
         */
        $data['actor_id'] = auth()->guard('user')->id();
        $data['process_in_queue'] = request()->boolean('process_in_queue');

        $import = $this->importRepository->create(
            array_merge(
                [
                    'file_path' => $this->storeImportFile(request()->file('file')),
                ],
                $data
            )
        );

        Event::dispatch('data_transfer.imports.create.after', $import);

        session()->flash('success', trans('admin::app.settings.data-transfer.imports.create-success'));

        return redirect()->route('admin.settings.data_transfer.imports.import', $import->id);
    }

    /**
     * Show the form for editing a new resource.
     */
    public function edit(int $id): View
    {
        $import = $this->findAuthorizedImport($id);

        return view('admin::settings.data-transfer.imports.edit', compact('import'));
    }

    /**
     * Update a resource in storage.
     */
    public function update(int $id): RedirectResponse
    {
        $importers = array_keys(config('importers'));

        $import = $this->findAuthorizedImport($id);

        $this->validate(request(), [
            'type' => 'required|in:'.implode(',', $importers),
            'action' => 'required|in:'.Import::ACTION_APPEND.','.Import::ACTION_DELETE,
            'validation_strategy' => 'required|in:'.Import::VALIDATION_STRATEGY_STOP_ON_ERROR.','.Import::VALIDATION_STRATEGY_SKIP_ERRORS,
            'allowed_errors' => 'required|integer|min:0',
            'field_separator' => 'required',
            'file' => $this->importFileRules(),
        ]);

        Event::dispatch('data_transfer.imports.update.before');

        $data = array_merge(
            request()->only([
                'type',
                'action',
                'process_in_queue',
                'validation_strategy',
                'validation_strategy',
                'allowed_errors',
                'field_separator',
            ]),
            [
                'state' => 'pending',
                'processed_rows_count' => 0,
                'invalid_rows_count' => 0,
                'errors_count' => 0,
                'errors' => null,
                'error_file_path' => null,
                'started_at' => null,
                'completed_at' => null,
                'summary' => null,
            ]
        );

        Storage::disk(Import::STORAGE_DISK)->delete($import->error_file_path ?? '');

        if (request()->file('file') && request()->file('file')->isValid()) {
            Storage::disk(Import::STORAGE_DISK)->delete($import->file_path);

            $data['file_path'] = $this->storeImportFile(request()->file('file'));
        }

        $data['actor_id'] = auth()->guard('user')->id();
        $data['process_in_queue'] = request()->boolean('process_in_queue');

        $import = $this->importRepository->update($data, $import->id);

        Event::dispatch('data_transfer.imports.update.after', $import);

        session()->flash('success', trans('admin::app.settings.data-transfer.imports.update-success'));

        return redirect()->route('admin.settings.data_transfer.imports.import', $import->id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        try {
            Storage::disk(Import::STORAGE_DISK)->delete($import->file_path);

            Storage::disk(Import::STORAGE_DISK)->delete($import->error_file_path ?? '');

            $this->importRepository->delete($id);

            return response()->json([
                'message' => trans('admin::app.settings.data-transfer.imports.delete-success'),
            ]);
        } catch (\Exception $e) {
        }

        return response()->json([
            'message' => trans('admin::app.settings.data-transfer.imports.delete-failed'),
        ], 500);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function import(int $id): View
    {
        $import = $this->findAuthorizedImport($id);

        $isValid = $this->importHelper
            ->setImport($import)
            ->isValid();

        if ($import->state == Import::STATE_LINKING) {
            if ($this->importHelper->isIndexingRequired()) {
                $state = Import::STATE_INDEXING;
            } else {
                $state = Import::STATE_COMPLETED;
            }
        } elseif ($import->state == Import::STATE_INDEXING) {
            $state = Import::STATE_COMPLETED;
        } else {
            $state = Import::STATE_COMPLETED;
        }

        $stats = $this->importHelper->stats($state);

        $import->unsetRelations();

        return view('admin::settings.data-transfer.imports.import', compact('import', 'isValid', 'stats'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function validateImport(int $id): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        $isValid = $this->importHelper
            ->setImport($import)
            ->validate();

        return new JsonResponse([
            'is_valid' => $isValid,
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function start(int $id): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        if (! $import->actor_id) {
            $import->newQuery()->whereKey($id)->whereNull('actor_id')->update(['actor_id' => auth()->guard('user')->id()]);
            $import->refresh();
        }

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], 400);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], 400);
        }

        if (
            $import->process_in_queue
            && config('queue.default') == 'sync'
        ) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.setup-queue-error'),
            ], 400);
        }

        /**
         * Set the import state to processing
         */
        if ($import->state == Import::STATE_VALIDATED) {
            $this->importHelper->started();
        }

        /**
         * Get the first pending batch to import
         */
        $importBatch = $import->batches->where('state', Import::STATE_PENDING)->first();

        if ($importBatch) {
            /**
             * Start the import process
             */
            try {
                if ($import->process_in_queue) {
                    $this->importHelper->start();
                } else {
                    $this->importHelper->start($importBatch);
                }
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], 400);
            }
        } else {
            if ($this->importHelper->isLinkingRequired()) {
                $this->importHelper->linking();
            } elseif ($this->importHelper->isIndexingRequired()) {
                $this->importHelper->indexing();
            } else {
                $this->importHelper->completed();
            }
        }

        return new JsonResponse([
            'stats' => $this->importHelper->stats(Import::STATE_PROCESSED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function link(int $id): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], 400);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], 400);
        }

        /**
         * Set the import state to linking
         */
        if ($import->state == Import::STATE_PROCESSED) {
            $this->importHelper->linking();
        }

        /**
         * Get the first processing batch to link
         */
        $importBatch = $import->batches->where('state', Import::STATE_PROCESSED)->first();

        /**
         * Set the import state to linking/completed
         */
        if ($importBatch) {
            /**
             * Start the resource linking process
             */
            try {
                $this->importHelper->link($importBatch);
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], 400);
            }
        } else {
            if ($this->importHelper->isIndexingRequired()) {
                $this->importHelper->indexing();
            } else {
                $this->importHelper->completed();
            }
        }

        return new JsonResponse([
            'stats' => $this->importHelper->stats(Import::STATE_LINKED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function indexData(int $id): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], 400);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], 400);
        }

        /**
         * Set the import state to linking
         */
        if ($import->state == Import::STATE_LINKED) {
            $this->importHelper->indexing();
        }

        /**
         * Get the first processing batch to link
         */
        $importBatch = $import->batches->where('state', Import::STATE_LINKED)->first();

        /**
         * Set the import state to linking/completed
         */
        if ($importBatch) {
            /**
             * Start the resource linking process
             */
            try {
                $this->importHelper->index($importBatch);
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], 400);
            }
        } else {
            /**
             * Set the import state to completed
             */
            $this->importHelper->completed();
        }

        return new JsonResponse([
            'stats' => $this->importHelper->stats(Import::STATE_INDEXED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Returns import stats
     */
    public function stats(int $id, string $state = Import::STATE_PROCESSED): JsonResponse
    {
        $import = $this->findAuthorizedImport($id);

        $stats = $this->importHelper
            ->setImport($import)
            ->stats($state);

        return new JsonResponse([
            'stats' => $stats,
            'stuck' => $this->importHelper->isStuck(),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Download import error report
     */
    public function downloadSample(string $type)
    {
        $importer = config('importers.'.$type);

        $content = Storage::get($importer['sample_path']);

        /**
         * Append the user defined attribute codes as extra columns so the downloaded sample always
         * reflects the custom attributes configured for the entity type. Only codes that are valid
         * import column names (lowercase, matching the importer's column rule) are included so the
         * generated sample remains importable.
         */
        $customAttributeCodes = $this->attributeRepository
            ->findWhere(['entity_type' => $type, 'is_user_defined' => 1])
            ->pluck('code')
            ->filter(fn ($code) => preg_match('/^[a-z][a-z0-9_]*$/', $code))
            ->all();

        if (! empty($customAttributeCodes)) {
            $content = $this->appendColumnsToCsv($content, $customAttributeCodes);
        }

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.basename($importer['sample_path']).'"',
        ]);
    }

    /**
     * Append the given columns to the header row and an empty value to every data row of a CSV.
     */
    protected function appendColumnsToCsv(string $content, array $columns): string
    {
        $lines = preg_split('/\r\n|\r|\n/', rtrim($content, "\r\n"));

        $suffix = str_repeat(',', count($columns));

        return collect($lines)
            ->filter(fn ($line) => $line !== '')
            ->map(fn ($line, $index) => $index === 0
                ? $line.','.implode(',', $columns)
                : $line.$suffix)
            ->implode("\n")."\n";
    }

    /**
     * Download import source file
     */
    public function download(int $id): StreamedResponse
    {
        $import = $this->findAuthorizedImport($id);

        return $this->downloadImportFile($import->file_path);
    }

    /**
     * Download import error report
     */
    public function downloadErrorReport(int $id): StreamedResponse
    {
        $import = $this->findAuthorizedImport($id);

        return $this->downloadImportFile($import->error_file_path);
    }

    /**
     * Validation rules for an uploaded import file.
     *
     * Both rules are needed. `mimes` checks only the type sniffed from the content, so a file whose
     * first line is plain text passes it under any name, `report.html` included; `extensions` checks
     * the name the client sent.
     */
    protected function importFileRules(): string
    {
        $extensions = implode(',', self::ALLOWED_EXTENSIONS);

        /**
         * `txt` stays acceptable as content: a header-only, single-column or semicolon-delimited CSV
         * is sniffed as `text/plain`, which guesses to `txt`. The `extensions` rule is what keeps
         * `.txt` and `.html` names out.
         */
        $contentTypes = implode(',', [...self::ALLOWED_EXTENSIONS, 'txt']);

        return "extensions:{$extensions}|mimes:{$contentTypes}";
    }

    /**
     * Store an uploaded import file on the private disk under a random name.
     *
     * The client's file name is never used on disk: it is attacker controlled, and a name derived
     * from it (or from a timestamp) can be guessed. Only the extension is kept, because it selects
     * the reader and the error report format; the `extensions` rule has already limited it to the
     * types the importer accepts.
     */
    protected function storeImportFile(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return $file->storeAs(
            Import::STORAGE_DIRECTORY,
            Str::random(40).'.'.$extension,
            Import::STORAGE_DISK
        );
    }

    /**
     * Stream an import file from the private disk, or answer 404 when it is gone.
     */
    protected function downloadImportFile(?string $path): StreamedResponse
    {
        $disk = Storage::disk(Import::STORAGE_DISK);

        abort_if(empty($path) || ! $disk->exists($path), 404);

        return $disk->download($path);
    }

    protected function findAuthorizedImport(int $id): ImportModel
    {
        $import = $this->importRepository->findOrFail($id);
        $actor = auth()->guard('user')->user();

        abort_if($actor->view_permission !== 'global' && $actor->id != $import->actor_id, 401);

        return $import;
    }
}
