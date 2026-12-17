<?php

namespace Database\Seeders;

use App\Models\SalesCompany;
use Illuminate\Database\Seeder;

/**
 * The companies that issue TR forms, one per brand a buyer can book (URS W2, "Forms to create").
 *
 * Every deploy runs this. It only adds a company that is missing; details edited on the
 * Sales companies page (address, bank accounts, next TR number) are never overwritten.
 * Bank account numbers are entered on that page, not kept in the code.
 */
class SalesCompanySeeder extends Seeder
{
    public function run(): void
    {
        $companies = [
            'laundrybar' => [
                'booking_label' => 'LaundryBar',
                'name' => 'City Coin Laundry Sdn Bhd',
                'registration_no' => '910338-D',
                'address' => "No 13, Jalan Perindustrian Desa Aman 1B, Industri Desa Aman,\n52200 Kepong, Kuala Lumpur",
                'phone' => '+603 6279 9010',
                'website' => 'www.laundrybar.com.my',
                'bank_payee' => 'City Coin Laundry Sdn Bhd',
                'tr_prefix' => 'LB',
            ],
            'laundrylab' => [
                'booking_label' => 'LaundryLab',
                'name' => 'LaundryLab Venture',
                'bank_payee' => 'LaundryLab Venture',
                'tr_prefix' => 'LL',
            ],
            'zumo' => [
                'booking_label' => 'Zumo',
                'name' => 'Zumo Venture',
                'bank_payee' => 'Zumo Venture',
                'tr_prefix' => 'ZV',
            ],
            'alacart' => [
                'booking_label' => 'Ala carte',
                'name' => 'CC Laundry Solution Sdn Bhd',
                'bank_payee' => 'CC Laundry Solution Sdn Bhd',
                'tr_prefix' => 'CC',
            ],
        ];

        foreach ($companies as $code => $details) {
            SalesCompany::query()->firstOrCreate(['code' => $code], $details);
        }
    }
}
