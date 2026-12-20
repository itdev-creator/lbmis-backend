<?php

namespace App\Http\Controllers;

use App\Models\PriceItem;
use App\Models\SalesOrder;
use Illuminate\Contracts\View\View;

/**
 * The TR form laid out like the paper form, for printing or saving as PDF from the browser.
 */
class SalesOrderPrintController extends Controller
{
    public function __invoke(SalesOrder $salesOrder): View
    {
        $salesOrder->loadMissing(['company', 'items', 'salesPerson', 'approver']);

        // The printed rows of the paper form, with this order's figures filled in, then any other items.
        $standard = PriceItem::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->pluck('description')->all();
        $byDescription = $salesOrder->items->keyBy('description');
        $rows = [];
        foreach ($standard as $description) {
            $rows[] = ['description' => (string) $description, 'item' => $byDescription->get($description)];
        }
        foreach ($salesOrder->items as $item) {
            if (! in_array($item->description, $standard, true)) {
                $rows[] = ['description' => $item->description, 'item' => $item];
            }
        }

        return view('sales-orders.print', [
            'order' => $salesOrder,
            'company' => $salesOrder->company,
            'rows' => $rows,
            'notes' => (array) config('lbmis.sales.important_notes', []),
        ]);
    }
}
