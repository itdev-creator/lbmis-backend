<?php

namespace App\Models;

use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An in-house team or an outside contractor that Project gives a job to (URS W1 step 4).
 *
 * @property bool $is_internal
 * @property bool $is_active
 */
#[Fillable(['name', 'trade', 'is_internal', 'contact_name', 'phone', 'email', 'is_active'])]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function displayName(): string
    {
        return $this->trade !== null && $this->trade !== '' ? "{$this->name} ({$this->trade})" : $this->name;
    }
}
