{{-- A list of customer or franchisee documents. Needs $documents; $canDelete adds a delete
     button calling the component's deleteDocument(id). --}}
@if ($documents->isEmpty())
    <flux:text size="sm">{{ __('Nothing uploaded yet.') }}</flux:text>
@else
    <div class="flex flex-wrap gap-2">
        @foreach ($documents as $document)
            <span class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700" wire:key="doc-{{ $document->id }}">
                <a href="{{ route('documents.show', $document) }}" target="_blank" class="inline-flex items-center gap-1 hover:underline">
                    @if ($document->isImage())
                        <flux:icon.photo class="size-4" />
                    @else
                        <flux:icon.document class="size-4" />
                    @endif
                    <span class="font-medium">{{ $document->kindLabel() }}</span>
                    <span class="text-zinc-500">{{ \Illuminate\Support\Str::limit($document->original_name, 28) }}</span>
                </a>
                @if ($canDelete ?? false)
                    <button type="button" class="ms-1 text-zinc-400 hover:text-red-600" wire:click="deleteDocument({{ $document->id }})" wire:confirm="{{ __('Delete this file?') }}" title="{{ __('Delete') }}">&times;</button>
                @endif
            </span>
        @endforeach
    </div>
@endif
