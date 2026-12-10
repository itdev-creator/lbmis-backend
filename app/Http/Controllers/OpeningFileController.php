<?php

namespace App\Http\Controllers;

use App\Models\OpeningTaskFile;
use App\Models\User;
use App\Services\Openings\TaskPermissions;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens an uploaded evidence file for anyone who can see the opening. Files are never public.
 */
class OpeningFileController extends Controller
{
    public function __invoke(Request $request, OpeningTaskFile $file, TaskPermissions $permissions): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($permissions->canSee($user, $file->task), 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->path), 404);

        $inline = $file->isImage() || $file->mime === 'application/pdf';

        return $inline
            ? $disk->response($file->path, $file->original_name)
            : $disk->download($file->path, $file->original_name);
    }
}
