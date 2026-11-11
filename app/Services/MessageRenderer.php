<?php

namespace App\Services;

use App\Enums\MessageTemplateCategory;
use App\Models\MessageTemplate;

/**
 * Plantillas de mensaje: variables, render y predeterminadas (F1-NOTIF).
 * Texto reutilizado por WhatsApp (enlace wa.me manual) y por el correo automático (NotificationService).
 */
final class MessageRenderer
{
    /** @var list<string> */
    public const VARIABLES = ['{paciente}', '{clinica}', '{cuando}', '{servicio}', '{doctor}', '{enlace}'];

    /** Plantillas que usa el flujo de seguimiento; se crean si faltan (sin pisar lo que edite la clínica). */
    public const DEFAULTS = [
        'recall_notice_1' => ['seguimiento', 'Control: aviso 1', 'Hola {paciente}, le saluda {clinica}. Ya le corresponde su control dental desde el {cuando}. ¿Le ayudamos a agendarlo? {enlace}'],
        'recall_notice_2' => ['seguimiento', 'Control: aviso 2', 'Hola {paciente}, le recordamos su control dental en {clinica}. ¿Coordinamos una cita? {enlace}'],
        'recall_notice_3' => ['seguimiento', 'Control: aviso 3', 'Hola {paciente}, {clinica} lo extraña. Escríbanos y le ayudamos a coordinar su control. {enlace}'],
        'reactivacion' => ['reactivacion', 'Reactivación (6+ meses)', 'Hola {paciente}, hace tiempo no lo vemos en {clinica}. Su salud bucal es importante: agende su próxima cita aquí. {enlace}'],
        'appointment_reminder' => ['recordatorio', 'Recordatorio de cita', 'Hola {paciente}, le recordamos su cita en {clinica} el {cuando} con {doctor} para {servicio}. Si no puede asistir, avísenos.'],
        'appointment_created' => ['recordatorio', 'Cita registrada', 'Hola {paciente}, su cita en {clinica} quedó registrada para el {cuando} con {doctor} ({servicio}). Si necesita cambiarla, avísenos.'],
        'appointment_rescheduled' => ['recordatorio', 'Cita reprogramada', 'Hola {paciente}, su cita en {clinica} fue reprogramada para el {cuando} con {doctor}. Si no le acomoda, avísenos.'],
        'appointment_cancelled' => ['recordatorio', 'Cita cancelada', 'Hola {paciente}, su cita del {cuando} en {clinica} fue cancelada. Escríbanos para coordinar una nueva fecha. {enlace}'],
        'quote_sent' => ['cobro', 'Presupuesto emitido', 'Hola {paciente}, {clinica} le envió su {servicio}. Vigente hasta el {cuando}. Consúltenos cualquier duda.'],
        'recall_created' => ['seguimiento', 'Control programado', 'Hola {paciente}, en {clinica} dejamos programado su próximo control dental para {cuando}. Le avisaremos cuando se acerque la fecha.'],
        'recall_due' => ['seguimiento', 'Control vencido', 'Hola {paciente}, ya le corresponde su control dental en {clinica} (desde {cuando}). Agende su cita aquí: {enlace}'],
        'payment_reminder' => ['cobro', 'Saldo pendiente', 'Hola {paciente}, tiene un saldo pendiente en {clinica}. Si desea, le enviamos el detalle por este medio.'],
    ];

    /**
     * @param  array<string, string>  $values  clave = variable sin llaves (paciente, clinica, ...)
     */
    public function render(string $body, array $values): string
    {
        $replacements = [];
        foreach ($values as $name => $value) {
            $replacements['{'.$name.'}'] = $value;
        }

        return strtr($body, $replacements);
    }

    /** @return list<string> variables desconocidas dentro del texto */
    public function unknownVariables(string $body): array
    {
        preg_match_all('/\{[^{}]*\}/u', $body, $matches);

        return array_values(array_unique(array_diff($matches[0], self::VARIABLES)));
    }

    /** Crea las predeterminadas que falten para la clínica actual. */
    public function ensureDefaults(): void
    {
        foreach (self::DEFAULTS as $key => [$category, $name, $body]) {
            MessageTemplate::query()->firstOrCreate(
                ['key' => $key],
                [
                    'name' => $name,
                    'category' => MessageTemplateCategory::from($category),
                    'body' => $body,
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * Cuerpo para enviar: plantilla de la clínica si existe; predeterminada si nunca se creó.
     * Null si la clínica la desactivó (el flujo no ofrece enviar).
     */
    public function bodyFor(string $key): ?string
    {
        $template = MessageTemplate::query()->where('key', $key)->first();

        if ($template === null) {
            return self::DEFAULTS[$key][2] ?? null;
        }

        return $template->is_active ? $template->body : null;
    }
}
