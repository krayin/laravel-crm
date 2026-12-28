<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\FileRepository;

return new class extends Migration
{
    public function up(): void
    {
        $private = Storage::disk(FileRepository::DISK);

        foreach (array_unique(['public', config('filesystems.default')]) as $disk) {
            if ($disk === FileRepository::DISK) {
                continue;
            }

            $source = Storage::disk($disk);
            $paths = $source->allFiles(FileRepository::DIRECTORY);

            if (
                $paths
                && $source instanceof LocalFilesystemAdapter
                && $private instanceof LocalFilesystemAdapter
                && realpath($source->path('')) === realpath($private->path(''))
            ) {
                if ($disk === 'public') {
                    throw new RuntimeException('The public and private activity attachment disks must use different directories.');
                }

                continue;
            }

            foreach ($paths as $path) {
                $this->moveFile($source, $private, $path);
            }
        }
    }

    private function moveFile(FilesystemAdapter $source, FilesystemAdapter $private, string $path): void
    {
        $size = $source->size($path);

        if ($private->fileExists($path)) {
            if ($private->size($path) !== $size) {
                throw new RuntimeException("Conflicting activity attachment at [{$path}].");
            }
        } else {
            $temporaryPath = $path.'.'.Str::random(40).'.tmp';
            $stream = $source->readStream($path);

            if (! is_resource($stream)) {
                throw new RuntimeException("Unable to read activity attachment [{$path}].");
            }

            try {
                // Keep the final path absent until the copy is complete so retries can safely skip it.
                if (
                    ! $private->writeStream($temporaryPath, $stream)
                    || $private->size($temporaryPath) !== $size
                    || ! $private->move($temporaryPath, $path)
                ) {
                    throw new RuntimeException("Unable to move activity attachment [{$path}] to private storage.");
                }
            } finally {
                fclose($stream);
                $private->delete($temporaryPath);
            }
        }

        if (! $source->delete($path)) {
            throw new RuntimeException("Unable to remove the legacy copy of activity attachment [{$path}].");
        }
    }

    public function down(): void
    {
        // Moving attachments back would make them publicly accessible again.
    }
};
