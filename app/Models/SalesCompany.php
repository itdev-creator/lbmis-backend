<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The company that sells under a brand and issues its TR forms.
 *
 * @property bool $is_active
 * @property int $next_tr_number
 */
#[Fillable([
    'code', 'booking_label', 'name', 'registration_no', 'address', 'phone', 'website', 'logo_path',
    'bank_payee', 'bank_accounts', 'tr_prefix', 'next_tr_number', 'is_active',
])]
class SalesCompany extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'next_tr_number' => 'integer',
        ];
    }

    /**
     * @return HasMany<SalesOrder, $this>
     */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /**
     * @return list<string>
     */
    public function bankAccountLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->bank_accounts) ?: [])));
    }

    public function formatTrNo(int $number): string
    {
        return $this->tr_prefix.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
