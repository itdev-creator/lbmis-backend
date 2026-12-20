<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A person who owns or runs franchisees: an owner, director or partner. Customers sign in;
 * franchisee companies don't. A customer can belong to many franchisees and the other way round.
 *
 * @property string $status pending | verified
 * @property CarbonImmutable|null $verified_at
 */
#[Fillable([
    'user_id', 'name', 'id_type', 'id_number', 'email', 'phone', 'address',
    'status', 'verified_by', 'verified_at', 'created_by', 'notes',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    public const ID_TYPES = [
        'mykad' => 'MyKad (IC)',
        'passport' => 'Passport',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Franchisee, $this>
     */
    public function franchisees(): BelongsToMany
    {
        return $this->belongsToMany(Franchisee::class)->withPivot(['position', 'is_primary'])->withTimestamps();
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }

    /**
     * Franchisees this customer acts for: both the customer and the franchisee are verified.
     *
     * @return list<int>
     */
    public function verifiedFranchiseeIds(): array
    {
        if (! $this->isVerified()) {
            return [];
        }

        $ids = $this->franchisees()
            ->where('franchisees.status', Franchisee::VERIFIED)
            ->pluck('franchisees.id')
            ->all();

        return array_values(array_map(fn ($id) => (int) $id, $ids));
    }
}
