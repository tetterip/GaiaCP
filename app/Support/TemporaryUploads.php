<?php

namespace App\Support;

use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

use function Livewire\on;

/**
 * Livewire's temporary uploads (storage/app/private/livewire-tmp), where a file waits until its form is saved.
 * Filament lets a page start an upload only for an upload field it really shows on its own sign-in pages; every other
 * component would hand a signed upload URL to anyone who asks, for any name. Here every component gets the same check,
 * and files left behind (an upload whose form was never saved) are deleted by gaiacp:prune-logs after a day, since
 * Livewire itself only clears them when the next upload finishes.
 */
class TemporaryUploads
{
    private const METHODS = ['_startUpload', '_finishUpload', '_uploadErrored', '_removeUpload'];

    public static function register(): void
    {
        on('call', function (object $component, string $method, array $params): void {
            if (! in_array($method, self::METHODS, true)) {
                return;
            }

            // Filament's own check already runs for these
            if (method_exists($component, 'shouldRestrictFileUploadsToSchemaComponents') && $component->shouldRestrictFileUploadsToSchemaComponents()) {
                return;
            }

            $name = $params[0] ?? ($params['name'] ?? null);

            abort_unless(
                is_string($name) && method_exists($component, 'isFileUploadForSchemaComponent') && $component->isFileUploadForSchemaComponent($name),
                403,
            );
        });
    }

    /** Deletes temporary uploads older than a day; returns how many. */
    public static function prune(): int
    {
        if (FileUploadConfiguration::isUsingS3()) {
            return 0;
        }

        $disk = FileUploadConfiguration::storage();
        $before = now()->subDay()->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles(FileUploadConfiguration::directory()) as $file) {
            // Another request may have deleted it meanwhile
            if ($disk->exists($file) && $disk->lastModified($file) < $before && $disk->delete($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
