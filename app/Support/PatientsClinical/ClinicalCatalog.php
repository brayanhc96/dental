<?php

namespace App\Support\PatientsClinical;

/**
 * Listas cerradas de la anamnesis normalizada (mismos valores que DentalPin `patients_clinical`;
 * etiquetas propias en español de Perú) y la lista de condiciones que ya usaba la anamnesis antigua.
 */
final class ClinicalCatalog
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    /** @var array<string, string> */
    public const SEVERITIES = [
        'low' => 'Leve',
        'medium' => 'Moderada',
        'high' => 'Alta',
        'critical' => 'Crítica',
    ];

    /** @var array<string, string> */
    public const ALLERGY_TYPES = [
        'drug' => 'Medicamento',
        'food' => 'Alimento',
        'material' => 'Material (látex, metales…)',
        'environmental' => 'Ambiental',
    ];

    /** @var array<string, string> */
    public const DISEASE_TYPES = [
        'cardiovascular' => 'Cardiovascular',
        'respiratory' => 'Respiratoria',
        'endocrine' => 'Endocrina',
        'neurological' => 'Neurológica',
        'autoimmune' => 'Autoinmune',
        'other' => 'Otra',
    ];

    /** @var array<string, string> */
    public const ALCOHOL = [
        'none' => 'No consume',
        'occasional' => 'Ocasional',
        'moderate' => 'Moderado',
        'heavy' => 'Frecuente',
    ];

    /** @var array<string, string> */
    public const RELATIONSHIPS = [
        'spouse' => 'Cónyuge o pareja',
        'parent' => 'Padre o madre',
        'child' => 'Hijo(a)',
        'sibling' => 'Hermano(a)',
        'friend' => 'Amigo(a)',
        'other' => 'Otro',
    ];

    /**
     * Condiciones de la anamnesis antigua (`medical_histories.conditions`): nombre y tipo de enfermedad.
     * Las tres primeras son las de riesgo que muestra el banner de recepción, por eso se marcan críticas.
     *
     * @var array<string, array{name: string, type: string, critical: bool}>
     */
    public const LEGACY_CONDITIONS = [
        'diabetes' => ['name' => 'Diabetes', 'type' => 'endocrine', 'critical' => true],
        'cardiovascular' => ['name' => 'Enfermedad cardiovascular', 'type' => 'cardiovascular', 'critical' => true],
        'hypertension' => ['name' => 'Hipertensión', 'type' => 'cardiovascular', 'critical' => true],
        'respiratory' => ['name' => 'Enfermedad respiratoria', 'type' => 'respiratory', 'critical' => false],
        'hepatitis' => ['name' => 'Hepatitis', 'type' => 'other', 'critical' => false],
        'hiv' => ['name' => 'VIH', 'type' => 'other', 'critical' => false],
        'anemia' => ['name' => 'Anemia', 'type' => 'other', 'critical' => false],
        'coagulation' => ['name' => 'Trastorno de la coagulación', 'type' => 'other', 'critical' => false],
        'epilepsy' => ['name' => 'Epilepsia', 'type' => 'neurological', 'critical' => false],
        'kidney' => ['name' => 'Enfermedad renal', 'type' => 'other', 'critical' => false],
        'thyroid' => ['name' => 'Trastorno de tiroides', 'type' => 'endocrine', 'critical' => false],
    ];

    /** Código de la condición libre «otra» de la anamnesis antigua. */
    public const LEGACY_OTHER = 'other';

    /** Nombre cuando la anamnesis marcaba «otra» sin texto. */
    public const LEGACY_OTHER_NAME = 'Otra condición';

    /**
     * @param  array<string, string>  $list
     */
    public static function label(array $list, ?string $key): ?string
    {
        return $key === null ? null : ($list[$key] ?? $key);
    }
}
