<?php

namespace Database\Seeders;

use App\Models\PriceItem;
use Illuminate\Database\Seeder;

/**
 * The TR form's item rows and machine models. Prices start at RM0: Admin fills them in on
 * Admin → Price list. Runs on every deploy but only fills an empty price list.
 */
class PriceListSeeder extends Seeder
{
    public function run(): void
    {
        if (PriceItem::query()->exists()) {
            return;
        }

        $items = [
            'Washer-14KG (drum 9:1) Euro std' => ['BC30', 'IA135'],
            'Washer-28KG (drum 9:1) Euro std' => ['BC80', 'IA80'],
            'Washer-15KG Combo (drum 9:1) Euro std' => ['SF155'],
            'Washer-27KG Combo (drum 9:1) Euro std' => ['SF275'],
            'Stack Dryer - 15KG' => ['DR355'],
            'Stack Dryer - 21KG' => ['DR445'],
            'Stack Washer Dryer - 14KG' => ['BSU30'],
            'Stack Washer Dryer - 23KG' => ['BSU50'],
            'Single Dryer - 21KG' => ['DR55'],
            'Single Dryer - 25KG' => [],
            'Token Changer' => [],
            'Chemical Dispenser' => [],
            'Branding' => [],
            'Renovation' => [],
            'Renovation Demolition' => [],
            'Transportation' => [],
            'Gas System' => [],
            'Lesen Suruhanjaya Tenaga (ST)' => [],
            'Token' => [],
            'Chemical' => [],
            'Laundrybag' => [],
            'Smart Controller Device' => [],
            'Chemical Vending Machine' => [],
        ];

        $sort = 0;
        foreach ($items as $description => $models) {
            $item = PriceItem::query()->create(['description' => $description, 'sort' => $sort += 10]);
            foreach ($models as $model) {
                $item->models()->create(['model' => $model]);
            }
        }
    }
}
