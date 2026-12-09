<?php

namespace App\Enums;

/**
 * Taxonomía de fotos clínicas y radiografías (réplica del vocabulario de DentalPin `media`).
 * Solo tiene sentido para archivos de tipo Foto o Radiografía; los documentos no llevan categoría.
 * Radiografía (archivo) ⇒ categoría `xray`; Foto ⇒ cualquier categoría salvo `xray`.
 */
enum MediaCategory: string
{
    case Intraoral = 'intraoral';
    case Extraoral = 'extraoral';
    case Xray = 'xray';
    case Clinical = 'clinical';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Intraoral => 'Intraoral',
            self::Extraoral => 'Extraoral',
            self::Xray => 'Radiografía',
            self::Clinical => 'Antes y después',
            self::Other => 'Otra',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Intraoral => 'Interior de la boca',
            self::Extraoral => 'Rostro y perfil',
            self::Xray => 'Imagen radiográfica',
            self::Clinical => 'Seguimiento del tratamiento',
            self::Other => 'Sin clasificar',
        };
    }

    /**
     * Vistas permitidas por categoría, con su etiqueta en pantalla.
     *
     * @return array<string, string>
     */
    public function subtypes(): array
    {
        return match ($this) {
            self::Intraoral => [
                'frontal' => 'Frontal',
                'lateral_left' => 'Lateral izquierda',
                'lateral_right' => 'Lateral derecha',
                'occlusal_upper' => 'Oclusal superior',
                'occlusal_lower' => 'Oclusal inferior',
                'palatal' => 'Palatina',
                'lingual' => 'Lingual',
            ],
            self::Extraoral => [
                'profile_left' => 'Perfil izquierdo',
                'profile_right' => 'Perfil derecho',
                'frontal_face' => 'Frontal de rostro',
                'smile' => 'Sonrisa',
                'rest' => 'En reposo',
                'three_quarter_left' => 'Tres cuartos izquierdo',
                'three_quarter_right' => 'Tres cuartos derecho',
            ],
            self::Xray => [
                'panoramic' => 'Panorámica',
                'periapical' => 'Periapical',
                'bitewing' => 'Aleta de mordida (bitewing)',
                'cephalometric_lateral' => 'Cefalométrica lateral',
                'cephalometric_pa' => 'Cefalométrica posteroanterior',
                'cbct' => 'Tomografía (CBCT)',
                'occlusal_xray' => 'Oclusal radiográfica',
            ],
            self::Clinical => [
                'before' => 'Antes',
                'after' => 'Después',
                'progress' => 'Avance',
                'reference' => 'Referencia',
            ],
            self::Other => [
                'portrait' => 'Retrato',
                'document_scan' => 'Documento escaneado',
                'model_photo' => 'Foto de modelo',
            ],
        };
    }

    public function firstSubtype(): string
    {
        return (string) array_key_first($this->subtypes());
    }

    public function subtypeLabel(?string $subtype): ?string
    {
        return $subtype === null ? null : ($this->subtypes()[$subtype] ?? null);
    }

    /**
     * Categorías que puede llevar una foto (todas menos radiografía).
     *
     * @return list<self>
     */
    public static function forPhotos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c !== self::Xray));
    }
}
