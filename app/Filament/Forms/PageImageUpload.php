<?php

namespace App\Filament\Forms;

use App\Support\PageImages;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * An upload of one picture kept like the images of Support → Pages (App\Support\PageImages): PNG, JPEG, GIF or WebP,
 * at most 5 MB, a random name on the public disk, shown through the page images route (no storage:link needed).
 * Used by a page's featured image and a product's image.
 */
class PageImageUpload
{
    public static function make(string $name = 'image'): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            ->disk(PageImages::DISK)
            ->directory(PageImages::FOLDER)
            ->visibility('public')
            ->acceptedFileTypes(PageImages::TYPES)
            ->maxSize(PageImages::MAX_KB)
            ->imagePreviewHeight('160')
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => PageImages::store($file))
            // The preview comes through the page images route, so it shows without storage:link
            ->getUploadedFileUsing(function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $uploaded = $component->getUploadedFile($file, $storedFileNames);

                if ($uploaded !== null) {
                    $uploaded['url'] = PageImages::url($file) ?? $uploaded['url'];
                }

                return $uploaded;
            });
    }
}
