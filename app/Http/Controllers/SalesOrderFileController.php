<?php

namespace App\Http\Controllers;

use App\Models\SalesOrderFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens a signed copy or receipt attached to a TR form. Files are never public.
 */
class SalesOrderFileController extends Controller
{
    public function __invoke(SalesOrderFile $file): StreamedResponse
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->path), 404);

        $inline = $file->isImage() || $file->mime === 'application/pdf';

        return $inline
            ? $disk->response($file->path, $file->original_name)
            : $disk->download($file->path, $file->original_name);
    }
}
