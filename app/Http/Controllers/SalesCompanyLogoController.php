<?php

namespace App\Http\Controllers;

use App\Models\SalesCompany;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A brand's logo, for the TR form letterhead.
 */
class SalesCompanyLogoController extends Controller
{
    public function __invoke(SalesCompany $company): StreamedResponse
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk((string) config('lbmis.documents_disk', 'documents'));
        abort_unless($company->logo_path !== null && $disk->exists($company->logo_path), 404);

        return $disk->response($company->logo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }
}
