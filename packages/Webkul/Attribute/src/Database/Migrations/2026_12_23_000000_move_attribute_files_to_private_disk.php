<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $private = Storage::disk('attribute-files');

        foreach (array_unique(['public', config('filesystems.default')]) as $name) {
            if ($name === 'attribute-files') {
                continue;
            }

            $source = Storage::disk($name);
            foreach (array_keys(config('attribute_entity_types')) as $type) {
                foreach ($source->allFiles($type) as $path) {
                    if (! preg_match('#^'.preg_quote($type, '#').'/[0-9]+/([^/]+)$#D', $path, $matches)) {
                        continue;
                    }

                    // Include orphaned hash-named uploads as well as older named files still in use.
                    if (! preg_match('/^[A-Za-z0-9]{40}(\.[A-Za-z0-9]+)?$/D', $matches[1])
                        && ! DB::table('attribute_values')->join('attributes', 'attributes.id', '=', 'attribute_values.attribute_id')
                            ->whereIn('attributes.type', ['file', 'image'])->where('text_value', $path)->exists()) {
                        continue;
                    }

                    $this->move($source, $private, $path);
                }
            }
        }
    }

    private function move(FilesystemAdapter $source, FilesystemAdapter $private, string $path): void
    {
        $temporary = $path.'.'.Str::random(32).'.tmp';
        $stream = $source->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read attribute file [{$path}].");
        }

        try {
            if (! $private->writeStream($temporary, $stream) || $private->size($temporary) !== $source->size($path)) {
                throw new RuntimeException("Incomplete copy of attribute file [{$path}].");
            }

            if ($private->exists($path)) {
                if (hash_file('sha256', $private->path($temporary)) !== hash_file('sha256', $private->path($path))) {
                    throw new RuntimeException("Conflicting attribute file [{$path}].");
                }
            } elseif (! $private->move($temporary, $path)) {
                throw new RuntimeException("Unable to move attribute file [{$path}].");
            }

            if (! $source->delete($path)) {
                throw new RuntimeException("Unable to remove legacy attribute file [{$path}].");
            }
        } finally {
            fclose($stream);
            $private->delete($temporary);
        }
    }

    public function down(): void
    {
        // Keep migrated files private.
    }
};
