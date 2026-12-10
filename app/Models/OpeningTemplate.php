<?php

namespace App\Models;

use App\Enums\OutletType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'is_active'])]
class OpeningTemplate extends Model
{
    public const CORPORATE = 'corporate';

    public const FRANCHISE = 'franchise';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<OpeningTemplateTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(OpeningTemplateTask::class)->orderBy('phase')->orderBy('sort');
    }

    /**
     * Corporate outlets (Own, JV) follow W1; franchise and Alacart outlets follow W2.
     */
    public static function codeFor(OutletType $type): string
    {
        return $type->isFranchise() ? self::FRANCHISE : self::CORPORATE;
    }
}
