<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Franchisee;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Saves and checks access to customer and franchisee documents (IC, SSM, licences).
 */
class DocumentStore
{
    public function store(Customer|Franchisee $owner, string $kind, UploadedFile $file, User $by): Document
    {
        if (! array_key_exists($kind, Document::KINDS)) {
            throw new CustomerException(__('Unknown document type.'));
        }

        $disk = (string) config('lbmis.documents_disk', 'documents');
        $folder = $owner instanceof Customer ? "customers/{$owner->id}" : "franchisees/{$owner->id}";
        $path = Storage::disk($disk)->putFile($folder, $file);

        if ($path === false) {
            throw new CustomerException(__('The file could not be saved. Try again.'));
        }

        // One IC front and one IC back per customer: a new upload replaces the old one.
        if (in_array($kind, ['id_front', 'id_back'], true)) {
            foreach ($owner->documents()->where('kind', $kind)->get() as $old) {
                Storage::disk($old->disk)->delete($old->path);
                $old->delete();
            }
        }

        return $owner->documents()->create([
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $by->id,
        ]);
    }

    public function delete(Document $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }

    /**
     * Staff who view customers, the customer themselves, and customers of the franchisee.
     */
    public function canSee(User $user, Document $document): bool
    {
        if ($user->can('customers.view')) {
            return true;
        }

        $owner = $document->documentable;
        $customer = $user->customer;

        if ($customer === null) {
            return false;
        }

        if ($owner instanceof Customer) {
            return $owner->id === $customer->id;
        }

        return $owner instanceof Franchisee
            && $customer->franchisees()->where('franchisees.id', $owner->id)->exists();
    }
}
