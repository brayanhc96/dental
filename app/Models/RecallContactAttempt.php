<?php

namespace App\Models;

use App\Enums\RecallChannel;
use App\Enums\RecallOutcome;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallContactAttempt extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => RecallChannel::class,
            'outcome' => RecallOutcome::class,
        ];
    }

    /** @return BelongsTo<Recall, $this> */
    public function recall(): BelongsTo
    {
        return $this->belongsTo(Recall::class);
    }
}
