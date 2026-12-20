<?php

namespace App\Models;

use App\Enums\SalesOrderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SalesOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A TR form (Sales Confirmation Order).
 *
 * @property SalesOrderStatus $status
 * @property CarbonImmutable $order_date
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $confirmed_at
 * @property string $amount_received
 * @property string $gross_total
 * @property string $sst_rate
 * @property string $sst_amount
 * @property string $grand_total
 */
#[Fillable([
    'sales_company_id', 'tr_no', 'status', 'order_date', 'received_from', 'payment_method',
    'payment_reference', 'amount_received', 'quotation_ref', 'gross_total', 'sst_rate', 'sst_amount',
    'grand_total', 'customer_name', 'ic_number', 'contact_no', 'email', 'outlet_address',
    'franchisee_id', 'customer_id', 'outlet_id', 'sales_person_id', 'created_by', 'submitted_at', 'approved_by',
    'approved_at', 'confirmed_by_name', 'confirmed_at', 'return_reason', 'notes',
])]
class SalesOrder extends Model
{
    /** @use HasFactory<SalesOrderFactory> */
    use HasFactory;

    public const FILE_KINDS = [
        'receipt' => 'Payment receipt',
        'quotation' => 'Quotation',
        'signed_copy' => 'Signed copy',
    ];

    public const PAYMENT_METHODS = [
        'cheque' => 'Bank cheque',
        'transfer' => 'Direct transfer',
        'card' => 'Credit card',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return [
            'status' => SalesOrderStatus::class,
            'order_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'confirmed_at' => 'date',
            'amount_received' => 'decimal:2',
            'gross_total' => 'decimal:2',
            'sst_rate' => 'decimal:2',
            'sst_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<SalesCompany, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(SalesCompany::class, 'sales_company_id');
    }

    /**
     * @return HasMany<SalesOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class)->orderBy('sort');
    }

    /**
     * @return HasMany<SalesOrderFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SalesOrderFile::class);
    }

    /**
     * @return BelongsTo<Franchisee, $this>
     */
    public function franchisee(): BelongsTo
    {
        return $this->belongsTo(Franchisee::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isEditable(): bool
    {
        return $this->status === SalesOrderStatus::Draft;
    }

    public function displayNo(): string
    {
        return $this->tr_no ?? __('Draft #:id', ['id' => $this->id]);
    }

    public static function money(string|int|float|null $amount): string
    {
        return 'RM '.number_format((float) $amount, 2);
    }
}
