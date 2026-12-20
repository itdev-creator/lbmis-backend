<?php

use App\Models\PriceItem;
use App\Models\PriceItemModel;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The TR form's rows and machine models with their prices. A price change only affects
 * TR forms filled in afterwards; saved forms keep their own prices.
 */
new #[Title('Price list')] class extends Component {
    // Item form
    public ?int $itemId = null;
    public string $description = '';
    public string $unit_price = '';
    public string $sort = '';
    public bool $is_active = true;

    // Model form
    public ?int $modelId = null;
    public ?int $modelItemId = null;
    public string $model = '';
    public string $model_price = '';
    public bool $model_active = true;

    /**
     * @return Collection<int, PriceItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return PriceItem::query()->with('models')->orderBy('sort')->orderBy('id')->get();
    }

    public function editItem(?int $id = null): void
    {
        Gate::authorize('sales.settings');
        $this->resetValidation();
        $this->reset(['itemId', 'description', 'unit_price', 'sort', 'is_active']);

        if ($id !== null) {
            $item = PriceItem::query()->findOrFail($id);
            $this->itemId = $item->id;
            $this->description = $item->description;
            $this->unit_price = $item->unit_price;
            $this->sort = (string) $item->sort;
            $this->is_active = $item->is_active;
        } else {
            $this->sort = (string) (((int) PriceItem::query()->max('sort')) + 10);
        }

        Flux::modal('item-form')->show();
    }

    public function saveItem(): void
    {
        Gate::authorize('sales.settings');
        $validated = $this->validate([
            'description' => ['required', 'string', 'max:255', Rule::unique('price_items', 'description')->ignore($this->itemId)],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'sort' => ['required', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['boolean'],
        ]);

        PriceItem::query()->updateOrCreate(['id' => $this->itemId ?? 0], [
            'description' => $validated['description'],
            'unit_price' => $validated['unit_price'] !== '' && $validated['unit_price'] !== null ? $validated['unit_price'] : 0,
            'sort' => (int) $validated['sort'],
            'is_active' => $validated['is_active'],
        ]);

        Flux::modal('item-form')->close();
        Flux::toast(variant: 'success', text: __('Item saved.'));
        unset($this->items);
    }

    public function editModel(int $itemId, ?int $id = null): void
    {
        Gate::authorize('sales.settings');
        $this->resetValidation();
        $this->reset(['modelId', 'model', 'model_price', 'model_active']);
        $this->modelItemId = PriceItem::query()->findOrFail($itemId)->id;

        if ($id !== null) {
            $model = PriceItemModel::query()->where('price_item_id', $itemId)->findOrFail($id);
            $this->modelId = $model->id;
            $this->model = $model->model;
            $this->model_price = $model->unit_price;
            $this->model_active = $model->is_active;
        }

        Flux::modal('model-form')->show();
    }

    public function saveModel(): void
    {
        Gate::authorize('sales.settings');
        $validated = $this->validate([
            'model' => ['required', 'string', 'max:50',
                Rule::unique('price_item_models', 'model')->where('price_item_id', $this->modelItemId)->ignore($this->modelId)],
            'model_price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'model_active' => ['boolean'],
        ]);

        PriceItemModel::query()->updateOrCreate(['id' => $this->modelId ?? 0], [
            'price_item_id' => $this->modelItemId,
            'model' => strtoupper(trim($validated['model'])),
            'unit_price' => $validated['model_price'],
            'is_active' => $validated['model_active'],
        ]);

        Flux::modal('model-form')->close();
        Flux::toast(variant: 'success', text: __('Model saved.'));
        unset($this->items);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Price list') }}</flux:heading>
            <flux:text class="mt-1">{{ __('The rows of the TR form. For an item with models, Sales picks the model and its price fills in. Saved TR forms keep their own prices.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="editItem">{{ __('New item') }}</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Item') }}</flux:table.column>
            <flux:table.column>{{ __('Models and prices (RM)') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Price without model (RM)') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->items as $item)
                <flux:table.row :key="$item->id">
                    <flux:table.cell>
                        <span class="{{ $item->is_active ? 'font-medium' : 'line-through opacity-60' }}">{{ $item->description }}</span>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($item->models as $model)
                                <button type="button" wire:click="editModel({{ $item->id }}, {{ $model->id }})" class="rounded-md border border-zinc-200 px-2 py-0.5 text-xs hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-700 {{ $model->is_active ? '' : 'line-through opacity-60' }}">
                                    {{ $model->model }} · {{ number_format((float) $model->unit_price, 2) }}
                                </button>
                            @endforeach
                            <button type="button" wire:click="editModel({{ $item->id }})" class="rounded-md px-2 py-0.5 text-xs text-zinc-500 hover:bg-zinc-50 dark:hover:bg-zinc-700">+ {{ __('model') }}</button>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ $item->models->isEmpty() ? number_format((float) $item->unit_price, 2) : '—' }}</flux:table.cell>
                    <flux:table.cell class="text-end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editItem({{ $item->id }})">{{ __('Edit') }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="item-form" class="w-full md:w-[32rem]">
        <form wire:submit="saveItem" class="space-y-5">
            <flux:heading size="lg">{{ $itemId ? __('Edit item') : __('New item') }}</flux:heading>
            <flux:input wire:model="description" :label="__('Description (as printed on the TR form)')" required />
            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="unit_price" type="number" step="0.01" min="0" :label="__('Price without model (RM)')" :description="__('Used when the item has no models.')" />
                <flux:input wire:model="sort" type="number" min="0" :label="__('Order on the form')" :description="__('Lower numbers come first.')" />
            </div>
            <flux:switch wire:model="is_active" :label="__('Shown on new TR forms')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="model-form" class="w-full md:w-[28rem]">
        <form wire:submit="saveModel" class="space-y-5">
            <flux:heading size="lg">{{ $modelId ? __('Edit model') : __('New model') }}</flux:heading>
            <flux:input wire:model="model" :label="__('Model')" :placeholder="__('e.g. BC30')" required />
            <flux:input wire:model="model_price" type="number" step="0.01" min="0" :label="__('Unit price (RM)')" required />
            <flux:switch wire:model="model_active" :label="__('Shown on new TR forms')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
