<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\FranchiseeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A franchisee: the company, business or cooperative that owns franchise and Alacart outlets.
 * Its people are customers (owners, directors, partners), who sign in. Paid modules come
 * from its active subscription.
 *
 * @property string $entity_type company | business | cooperative
 * @property string $status pending | verified
 */
#[Fillable([
    'company_name', 'entity_type', 'entity_subtype', 'registration_no', 'contact_name', 'email', 'phone',
    'address', 'is_active', 'status', 'verified_by', 'verified_at',
])]
class Franchisee extends Model
{
    /** @use HasFactory<FranchiseeFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Customer, $this>
     */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->withPivot(['position', 'is_primary'])->withTimestamps();
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Validation for the franchisee form, used by staff and by customers adding their own.
     *
     * @return array<string, mixed>
     */
    public static function formRules(?int $ignoreId, string $entityType): array
    {
        $entities = (array) config('lbmis.franchisee_entities', []);
        $subtypes = array_keys((array) ($entities[$entityType]['subtypes'] ?? []));

        return [
            'company_name' => ['required', 'string', 'max:255'],
            'entity_type' => ['required', 'in:'.implode(',', array_keys($entities))],
            'entity_subtype' => ['required', 'in:'.implode(',', $subtypes)],
            'registration_no' => ['required', 'string', 'max:50', 'unique:franchisees,registration_no'.($ignoreId !== null ? ','.$ignoreId : '')],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }

    public function entityLabel(): string
    {
        $type = config("lbmis.franchisee_entities.{$this->entity_type}");
        if (! is_array($type)) {
            return '';
        }

        return (string) ($type['subtypes'][$this->entity_subtype] ?? $type['label']);
    }

    /**
     * What the registration number is called for this entity: SSM ROC no., SSM ROB no. or SKM ID.
     */
    public function idLabel(): string
    {
        return (string) config("lbmis.franchisee_entities.{$this->entity_type}.id_label", 'Registration no.');
    }

    /**
     * @return HasMany<Outlet, $this>
     */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The subscription in force today: active, started, and not yet ended.
     */
    public function activeSubscription(): ?Subscription
    {
        $today = now()->toDateString();

        return $this->subscriptions()
            ->with('plan')
            ->where('status', SubscriptionStatus::Active->value)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
            ->latest('starts_at')
            ->first();
    }

    public function hasModule(string $module): bool
    {
        $plan = $this->activeSubscription()?->plan;

        return $plan !== null && $plan->includes($module);
    }
}
