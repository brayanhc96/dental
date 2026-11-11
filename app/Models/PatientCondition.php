<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientCondition extends Model
{
    use BelongsToClinic, SoftDeletes;

    /** Catálogo de condiciones (misma clave que medical_histories.conditions). */
    public const CATALOG = [
        'hypertension' => 'Hipertensión',
        'diabetes' => 'Diabetes',
        'cardiovascular' => 'Cardiovascular',
        'respiratory' => 'Respiratorio',
        'hepatitis' => 'Hepatitis',
        'hiv' => 'VIH',
        'anemia' => 'Anemia',
        'coagulation' => 'Coagulación',
        'epilepsy' => 'Epilepsia',
        'kidney' => 'Renal',
        'thyroid' => 'Tiroides',
    ];

    /** Condiciones que sí se muestran en el banner de riesgo de recepción (mínimo necesario). */
    public const BANNER = [
        'diabetes' => 'Diabetes',
        'cardiovascular' => 'Cardiopatía',
        'hypertension' => 'Hipertensión',
    ];

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
