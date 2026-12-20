<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\User;
use App\Services\Customers\DocumentStore;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens a customer or franchisee document for those allowed to see it. Never public.
 */
class DocumentController extends Controller
{
    public function __invoke(Request $request, Document $document, DocumentStore $documents): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($documents->canSee($user, $document), 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->path), 404);

        return $document->isImage() || $document->mime === 'application/pdf'
            ? $disk->response($document->path, $document->original_name)
            : $disk->download($document->path, $document->original_name);
    }
}
