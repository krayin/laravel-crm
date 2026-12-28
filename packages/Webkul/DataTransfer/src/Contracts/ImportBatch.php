<?php

namespace Webkul\DataTransfer\Contracts;

use Illuminate\Database\Eloquent\Model;
use Webkul\DataTransfer\Models\Import;

/**
 * @phpstan-require-extends Model
 *
 * @property-read Import $import
 * @property array<int, array<string, mixed>> $data
 */
interface ImportBatch {}
