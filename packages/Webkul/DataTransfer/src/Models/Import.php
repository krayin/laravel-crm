<?php

namespace Webkul\DataTransfer\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\DataTransfer\Contracts\Import as ImportContract;

/**
 * @property int|null $actor_id
 * @property string $type
 * @property string $action
 * @property string $state
 * @property int $processed_rows_count
 * @property int|bool $process_in_queue
 * @property string $file_path
 * @property string|null $error_file_path
 * @property-read Collection<int, ImportBatch> $batches
 */
class Import extends Model implements ImportContract
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'actor_id',
        'state',
        'process_in_queue',
        'type',
        'action',
        'validation_strategy',
        'validation_strategy',
        'allowed_errors',
        'processed_rows_count',
        'invalid_rows_count',
        'errors_count',
        'errors',
        'field_separator',
        'file_path',
        'error_file_path',
        'summary',
        'started_at',
        'completed_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'summary' => 'array',
        'errors' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Get the batches belonging to this import.
     */
    public function batches(): HasMany
    {
        return $this->hasMany(ImportBatchProxy::modelClass());
    }

    /**
     * Get the file name.
     */
    public function getFileNameAttribute(): string
    {
        return preg_replace('/^\d+-/', '', basename((string) $this->file_path));
    }
}
