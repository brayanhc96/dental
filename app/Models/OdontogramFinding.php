<?php

namespace App\Models;

use App\Enums\FindingCondition;
use App\Enums\FindingOrigin;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property FindingCondition $condition
 * @property FindingOrigin $origin
 * @property list<string>|null $surfaces
 * @property int|null $tooth
 * @property int|null $tooth_to
 * @property string|null $finding_code
 * @property string|null $abbreviation
 * @property string|null $arch
 * @property MinsaFinding|null $catalog
 */
class OdontogramFinding extends Model
{
    use BelongsToClinic;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth' => 'integer',
            'tooth_to' => 'integer',
            'teeth' => 'array',
            'surfaces' => 'array',
            'condition' => FindingCondition::class,
            'variant' => 'array',
            'stroke' => 'array',
            'origin' => FindingOrigin::class,
            'recorded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Odontogram, $this>
     */
    public function odontogram(): BelongsTo
    {
        return $this->belongsTo(Odontogram::class);
    }

    /**
     * @return BelongsTo<MinsaFinding, $this>
     */
    public function catalog(): BelongsTo
    {
        return $this->belongsTo(MinsaFinding::class, 'finding_code', 'code');
    }
}
