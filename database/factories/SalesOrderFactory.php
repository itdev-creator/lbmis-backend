<?php

namespace Database\Factories;

use App\Enums\SalesOrderStatus;
use App\Models\SalesCompany;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft TR form with no items. Use App\Services\Sales\SalesOrders for real ones.
 *
 * @extends Factory<SalesOrder>
 */
class SalesOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_company_id' => fn () => SalesCompany::query()->firstOrCreate(
                ['code' => 'laundrybar'],
                ['booking_label' => 'LaundryBar', 'name' => 'City Coin Laundry Sdn Bhd', 'tr_prefix' => 'LB'],
            )->id,
            'status' => SalesOrderStatus::Draft,
            'order_date' => now()->toDateString(),
            'customer_name' => fake()->name(),
            'contact_no' => fake()->numerify('01#-#######'),
            'email' => fake()->safeEmail(),
            'sst_rate' => 8,
        ];
    }
}
