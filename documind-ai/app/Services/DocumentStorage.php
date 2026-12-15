<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DocumentStorage
{
    public static function diskName(): string
    {
        return config('filesystems.document_disk', 'local');
    }

    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(self::diskName());
    }

    public static function localFile(string $path): array
    {
        $disk = self::disk();

        if (self::diskName() === 'local') {
            return [
                'path' => $disk->path($path),
                'temporary' => false,
            ];
        }

        $temp = tempnam(sys_get_temp_dir(), 'documind-');

        if ($temp === false) {
            throw new RuntimeException(
                'Unable to create temporary document.'
            );
        }

        $input = null;
        $output = null;

        try {
            $input = $disk->readStream($path);

            if (! is_resource($input)) {
                throw new RuntimeException(
                    'Unable to read stored document.'
                );
            }

            $output = fopen($temp, 'wb');

            if (! is_resource($output)) {
                throw new RuntimeException(
                    'Unable to open temporary document.'
                );
            }

            $bytes = stream_copy_to_stream($input, $output);

            if ($bytes === false || $bytes === 0) {
                throw new RuntimeException(
                    'Unable to copy stored document.'
                );
            }

            fclose($output);
            $output = null;

            clearstatcache(true, $temp);

            return [
                'path' => $temp,
                'temporary' => true,
            ];
        } catch (Throwable $exception) {
            if (is_resource($output)) {
                fclose($output);
                $output = null;
            }

            @unlink($temp);

            throw $exception;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }

            if (is_resource($output)) {
                fclose($output);
            }
        }
    }

    public static function cleanup(array $file): void
    {
        if ($file['temporary'] ?? false) {
            @unlink($file['path']);
        }
    }
}
