<?php

namespace Database\Seeders\Demo;

/**
 * Pacientes 100 % ficticios para la demo local (DNI 9999xxxx, teléfonos 900000xxx, correos @demo.test).
 * Ningún dato corresponde a una persona real.
 *
 * Hallazgos con códigos y siglas del catálogo MINSA (NTS 188, database/data/minsa_hallazgos.json).
 * El color no se decide aquí: los hallazgos de color fijo no llevan condición y el servicio aplica la norma;
 * los de «azul bueno / rojo malo» llevan 'good' (azul) o 'bad' (rojo).
 *
 * Visitas: [días desde hoy, resultado, motivo]. Resultado: completed | no_show | cancelled | scheduled | confirmed.
 * Notas: 'visit' es el índice de la visita (debe ser completed).
 * Plan: 'flow' = accepted | rejected_v2 | sent | draft | confirmed; 'done' son índices de 'items'.
 * Recalls: status = pending | no_answer | contacted_scheduled | declined | done | cancelled.
 */
final class DemoPatientCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function patients(): array
    {
        return [
            [
                'dni' => '99990001',
                'first_names' => 'Rosa Elena',
                'paternal_surname' => 'Huamán',
                'maternal_surname' => 'Ccori',
                'sex' => 'female',
                'birth_date' => '1984-03-14',
                'email' => 'rosa.huaman@demo.test',
                'district' => 'San Juan de Lurigancho',
                'occupation' => 'Contadora',
                'referral_source' => 'Recomendación',
                'guardian' => null,
                'dentist' => 'quispe',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Dolor al masticar en el lado izquierdo.',
                    'current_illnesses' => 'Hipertensión arterial controlada.',
                    'current_medications' => 'Losartán 50 mg cada 24 horas.',
                    'conditions' => ['hypertension'],
                ],
                'findings' => [
                    self::caries(36, 'CD', ['O']),
                    self::caries(46, 'CE', ['O']),
                    self::caries(26, 'CDP', ['O', 'M']),
                    self::restoration(16, 'R', ['O'], true),
                    self::restoration(37, 'AM', ['O', 'D'], false),
                    self::tooth('tratamiento_conductos', 25, 'TC', true),
                    self::tooth('corona', 25, 'CMC', true),
                    self::tooth('pieza_ausente', 38, 'DEX'),
                ],
                'chart_notes' => [
                    'Paciente hipertensa controlada. Controlar presión arterial antes de anestesia.',
                    'Caries de dentina en 36 y compromiso pulpar en 26. Amalgama 37 con filtración marginal.',
                ],
                'visits' => [
                    [-60, 'completed', 'Evaluación inicial'],
                    [-30, 'completed', 'Restauración pieza 36'],
                    [-12, 'no_show', 'Control de restauraciones'],
                    [5, 'confirmed', 'Endodoncia pieza 26'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Evaluación inicial. Dolor provocado al frío en 36, cede al retirar el estímulo. Dolor espontáneo nocturno en 26. Se solicita radiografía periapical.', 'teeth' => [36, 26], 'dx' => [['K02.1', 'definitive', [36]], ['K04.0', 'presumptive', [26]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Se realiza resina compuesta en 36 cara oclusal bajo aislamiento absoluto. Paciente tolera bien el procedimiento.', 'teeth' => [36], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Rehabilitación sector posterior',
                    'items' => [['OPE-RC', '1', '0', '36-O'], ['OPE-RS', '1', '0', '46-O'], ['END-GEN', '1', '50', '26'], ['OPE-CAMB', '1', '0', '37-OD']],
                    'flow' => 'accepted',
                    'done' => [0],
                    'payments' => [['fraction' => 'half', 'method' => 'yape']],
                ],
                'recalls' => [
                    ['reason' => 'hygiene', 'status' => 'contacted_scheduled', 'months' => 0, 'priority' => 'normal', 'note' => 'Profilaxis semestral.'],
                ],
            ],
            [
                'dni' => '99990002',
                'first_names' => 'Jorge Luis',
                'paternal_surname' => 'Mamani',
                'maternal_surname' => 'Quispe',
                'sex' => 'male',
                'birth_date' => '1971-07-22',
                'email' => 'jorge.mamani@demo.test',
                'district' => 'Villa El Salvador',
                'occupation' => 'Comerciante',
                'referral_source' => 'Facebook',
                'guardian' => null,
                'dentist' => 'salazar',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Quiere cambiar su prótesis inferior porque se mueve.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::range('protesis_parcial_fija', 34, 36, true),
                    self::tooth('pieza_ausente', 35, 'DEX'),
                    self::range('protesis_parcial_removible', 44, 47, false),
                    self::tooth('pieza_ausente', 46, 'DEX'),
                    self::tooth('pieza_ausente', 47, 'DEX'),
                    self::tooth('implante_dental', 24, 'IMP', true),
                    self::tooth('remanente_radicular', 16, 'RR'),
                    self::tooth('movilidad_patologica', 31, 'M2'),
                    self::tooth('superficie_desgastada', 13, 'DES'),
                    self::restoration(26, 'AM', ['O'], true),
                    self::tooth('tratamiento_conductos', 21, 'TC', true),
                    self::tooth('corona', 21, 'CLM', true),
                ],
                'chart_notes' => [
                    'Prótesis parcial removible inferior desadaptada; ganchos con holgura.',
                    'Remanente radicular de 16 indicado para exodoncia antes de la nueva prótesis.',
                ],
                'visits' => [
                    [-50, 'completed', 'Evaluación de rehabilitación'],
                    [-21, 'cancelled', 'Paciente viajó a provincia'],
                    [-7, 'completed', 'Radiografía panorámica'],
                    [9, 'scheduled', 'Exodoncia remanente 16'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Edentulismo parcial inferior posterior. Remanente radicular en 16 sin síntomas. Prótesis removible inferior en mal estado.', 'teeth' => [16, 46, 47], 'dx' => [['K08.3', 'definitive', [16]], ['K08.1', 'definitive', [46, 47]]]],
                    ['visit' => 2, 'kind' => 'evolution', 'body' => 'Se toma radiografía panorámica. Implante 24 con buena oseointegración. Se explica el plan por etapas.', 'teeth' => [24], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Rehabilitación protésica inferior',
                    'items' => [['CIR-EXO-RR', '1', '0', '16'], ['PRO-PPR', '1', '0', null], ['RX-PAN', '1', '0', null], ['PRO-COR', '1', '0', '14']],
                    'flow' => 'rejected_v2',
                    'reject_reason' => 'El paciente pide fraccionar el tratamiento',
                    'remove_on_v2' => [3],
                    'done' => [2],
                    'payments' => [['fraction' => 'third', 'method' => 'transfer']],
                ],
                'recalls' => [
                    ['reason' => 'implant_review', 'status' => 'pending', 'months' => 3, 'priority' => 'normal', 'note' => 'Control anual del implante 24.'],
                    ['reason' => 'post_op', 'status' => 'done', 'months' => -1, 'priority' => 'normal', 'note' => 'Control post evaluación.'],
                ],
            ],
            [
                'dni' => '99990003',
                'first_names' => 'Valentina Sofía',
                'paternal_surname' => 'Rojas',
                'maternal_surname' => 'Paredes',
                'sex' => 'female',
                'birth_date' => '2019-05-09',
                'email' => 'carla.paredes@demo.test',
                'district' => 'Los Olivos',
                'occupation' => null,
                'referral_source' => 'Recomendación',
                'guardian' => ['name' => 'Carla Paredes Soto', 'dni' => '99990103', 'relationship' => 'Madre', 'phone' => '900000103'],
                'dentist' => 'quispe',
                'dentition' => 'mixed',
                'history' => [
                    'reason_for_visit' => 'Control de rutina y manchas en muelas de leche.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::sealant(16, ['O'], true),
                    self::sealant(26, ['O'], true),
                    self::tooth('fosas_fisuras_profundas', 36, 'FFP'),
                    self::tooth('fosas_fisuras_profundas', 46, 'FFP'),
                    self::caries(75, 'CD', ['O', 'D']),
                    self::caries(84, 'CE', ['O']),
                    self::tooth('pulpotomia', 85, 'PP', true),
                    self::restoration(74, 'R', ['O'], true),
                    self::tooth('pieza_en_erupcion', 12),
                    self::tooth('pieza_en_erupcion', 22),
                    self::provisional(65, ['O']),
                ],
                'chart_notes' => [
                    'Dentición mixta. Fosas y fisuras profundas en primeros molares inferiores.',
                    'Buena colaboración de la paciente. Reforzar técnica de cepillado con la madre.',
                ],
                'visits' => [
                    [-40, 'completed', 'Evaluación odontopediátrica'],
                    [-14, 'completed', 'Sellantes y flúor'],
                    [12, 'scheduled', 'Restauración pieza 75'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries de dentina en 75 y de esmalte en 84. Primeros molares permanentes con fosas profundas.', 'teeth' => [75, 84], 'dx' => [['K02.1', 'definitive', [75]], ['K02.0', 'definitive', [84]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Se colocan sellantes en 36 y aplicación de flúor barniz. Indicaciones a la madre: no comer por 2 horas.', 'teeth' => [36], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Prevención y operatoria infantil',
                    'items' => [['PRE-SEL', '1', '0', '36-O'], ['PRE-SEL', '1', '0', '46-O'], ['OPE-RC', '1', '0', '75-OD'], ['OPE-RS', '1', '0', '84-O'], ['PRE-FLU', '1', '0', null]],
                    'flow' => 'accepted',
                    'done' => [0, 4],
                    'payments' => [['fraction' => 'third', 'method' => 'plin']],
                ],
                'recalls' => [
                    ['reason' => 'hygiene', 'status' => 'no_answer', 'months' => 2, 'priority' => 'normal', 'note' => 'Profilaxis y flúor semestral.'],
                ],
            ],
            [
                'dni' => '99990004',
                'first_names' => 'Mateo Alejandro',
                'paternal_surname' => 'Chávez',
                'maternal_surname' => 'Flores',
                'sex' => 'male',
                'birth_date' => '2022-01-18',
                'email' => 'luis.chavez@demo.test',
                'district' => 'Comas',
                'occupation' => null,
                'referral_source' => 'Google',
                'guardian' => ['name' => 'Luis Chávez Ramos', 'dni' => '99990104', 'relationship' => 'Padre', 'phone' => '900000104'],
                'dentist' => 'quispe',
                'dentition' => 'child',
                'history' => [
                    'reason_for_visit' => 'Golpe en diente de adelante y muelas con caries.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::caries(54, 'CD', ['O']),
                    self::caries(64, 'CD', ['O', 'M']),
                    self::caries(74, 'CDP', ['O']),
                    self::caries(52, 'MB', ['V']),
                    self::caries(62, 'MB', ['V']),
                    self::tooth('fractura', 61),
                    self::restoration(84, 'R', ['O'], true),
                    self::tooth('remanente_radicular', 51, 'RR'),
                    self::tooth('extraccion_indicada', 51, 'EX'),
                ],
                'chart_notes' => [
                    'Dentición decidua. Traumatismo en sector anterior hace 3 meses.',
                    'Caries de infancia temprana. Se indica dieta sin azúcar entre comidas.',
                ],
                'visits' => [
                    [-20, 'completed', 'Evaluación odontopediátrica'],
                    [3, 'scheduled', 'Pulpectomía pieza 74'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries con compromiso pulpar en 74. Remanente radicular de 51 por traumatismo. Manchas blancas en 52 y 62.', 'teeth' => [74, 51], 'dx' => [['K04.1', 'presumptive', [74]], ['K08.3', 'definitive', [51]]]],
                ],
                'plan' => [
                    'title' => 'Tratamiento integral infantil',
                    'items' => [['END-PEC', '1', '0', '74'], ['OPE-RC', '1', '0', '54-O'], ['OPE-RC', '1', '0', '64-OM'], ['CIR-EXO-RR', '1', '0', '51'], ['PRE-FLU', '1', '0', null]],
                    'flow' => 'sent',
                    'done' => [],
                    'payments' => [],
                ],
                'recalls' => [
                    ['reason' => 'checkup', 'status' => 'pending', 'months' => 3, 'priority' => 'high', 'note' => 'Control de traumatismo anterior.'],
                ],
            ],
            [
                'dni' => '99990005',
                'first_names' => 'Carmen Rosa',
                'paternal_surname' => 'Gutiérrez',
                'maternal_surname' => 'Vargas',
                'sex' => 'female',
                'birth_date' => '1958-11-02',
                'email' => 'carmen.gutierrez@demo.test',
                'district' => 'Surquillo',
                'occupation' => 'Jubilada',
                'referral_source' => 'Recomendación',
                'guardian' => null,
                'dentist' => 'salazar',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Prótesis inferior nueva y limpieza.',
                    'current_illnesses' => 'Diabetes tipo 2 e hipertensión arterial.',
                    'current_medications' => 'Metformina 850 mg, aspirina 100 mg.',
                    'allergies' => 'Penicilina.',
                    'has_allergies' => true,
                    'conditions' => ['diabetes', 'hypertension'],
                ],
                'findings' => [
                    self::arch('edentulo_total', 'upper'),
                    self::arch('protesis_completa', 'upper', true),
                    self::tooth('pieza_ausente', 36, 'DEX'),
                    self::tooth('pieza_ausente', 37, 'DEX'),
                    self::tooth('pieza_ausente', 46, 'DEX'),
                    self::tooth('pieza_ausente', 47, 'DEX'),
                    self::range('protesis_parcial_removible', 37, 47, false),
                    self::tooth('movilidad_patologica', 41, 'M1'),
                    self::tooth('superficie_desgastada', 33, 'DES'),
                    self::tooth('superficie_desgastada', 43, 'DES'),
                    self::tooth('tratamiento_conductos', 44, 'TC', true),
                    self::tooth('corona', 44, 'CM', false),
                ],
                'chart_notes' => [
                    'Alergia a penicilina. Paciente diabética: citas por la mañana.',
                    'Edéntula superior con prótesis completa en buen estado. Removible inferior desadaptada.',
                ],
                'visits' => [
                    [-55, 'completed', 'Evaluación de prótesis'],
                    [-35, 'completed', 'Toma de impresiones'],
                    [-15, 'completed', 'Instalación de prótesis inferior'],
                    [14, 'scheduled', 'Control de prótesis'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Edentulismo parcial inferior. Gingivitis crónica generalizada leve. Se indica profilaxis antes de impresiones.', 'teeth' => null, 'dx' => [['K08.1', 'definitive', [36, 37, 46, 47]], ['K05.1', 'definitive', null]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Profilaxis y toma de impresiones con alginato para prótesis parcial removible inferior.', 'teeth' => null, 'dx' => []],
                    ['visit' => 2, 'kind' => 'evolution', 'body' => 'Instalación de prótesis parcial removible inferior. Se ajustan ganchos y oclusión. Indicaciones de higiene.', 'teeth' => null, 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Prótesis parcial removible inferior',
                    'items' => [['PRO-PPR', '1', '100', null], ['PRE-PRO', '1', '0', null]],
                    'flow' => 'accepted',
                    'done' => [0, 1],
                    'payments' => [['fraction' => 'full', 'method' => 'card']],
                ],
                'recalls' => [
                    ['reason' => 'treatment_followup', 'status' => 'done', 'months' => -1, 'priority' => 'normal', 'note' => 'Control de adaptación de prótesis.'],
                    ['reason' => 'hygiene', 'status' => 'declined', 'months' => 1, 'priority' => 'low', 'note' => 'Profilaxis semestral.'],
                ],
            ],
            [
                'dni' => '99990006',
                'first_names' => 'Diego Armando',
                'paternal_surname' => 'Torres',
                'maternal_surname' => 'Lázaro',
                'sex' => 'male',
                'birth_date' => '2009-08-30',
                'email' => 'ana.lazaro@demo.test',
                'district' => 'San Miguel',
                'occupation' => 'Estudiante',
                'referral_source' => 'Instagram',
                'guardian' => ['name' => 'Ana Lázaro Ruiz', 'dni' => '99990106', 'relationship' => 'Madre', 'phone' => '900000106'],
                'dentist' => 'quispe',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Controles de ortodoncia.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::range('aparato_ortodontico_fijo', 17, 27, true),
                    self::range('aparato_ortodontico_fijo', 37, 47, true),
                    self::tooth('pieza_ausente', 18, 'DNE'),
                    self::tooth('pieza_ausente', 28, 'DNE'),
                    self::tooth('pieza_ausente', 38, 'DNE'),
                    self::tooth('pieza_ausente', 48, 'DNE'),
                    self::caries(12, 'MB', ['V']),
                    self::caries(22, 'MB', ['V']),
                    self::between('diastema', 11, 21),
                ],
                'chart_notes' => [
                    'Ortodoncia fija superior e inferior en curso. Terceras molares no erupcionadas.',
                    'Manchas blancas por placa alrededor de brackets en 12 y 22. Reforzar higiene.',
                ],
                'visits' => [
                    [-45, 'completed', 'Evaluación de ortodoncia'],
                    [-16, 'completed', 'Control de ortodoncia'],
                    [2, 'confirmed', 'Control de ortodoncia'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Maloclusión clase I con diastema central. Desmineralización de esmalte en 12 y 22.', 'teeth' => [12, 22], 'dx' => [['K02.0', 'definitive', [12, 22]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Control mensual: cambio de arco superior 0.016 NiTi y ligaduras. Sin molestias.', 'teeth' => null, 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Ortodoncia fija',
                    'items' => [['ORT-EVA', '1', '0', null], ['ORT-CTL', '6', '0', null], ['PRE-PRO', '1', '0', null]],
                    'flow' => 'accepted',
                    'done' => [0],
                    'payments' => [['fraction' => 'third', 'method' => 'yape']],
                ],
                'recalls' => [
                    ['reason' => 'ortho_review', 'status' => 'pending', 'months' => 2, 'priority' => 'normal', 'note' => 'Revisión de avance de ortodoncia.'],
                ],
            ],
            [
                'dni' => '99990007',
                'first_names' => 'Lucía Fernanda',
                'paternal_surname' => 'Espinoza',
                'maternal_surname' => 'Arias',
                'sex' => 'female',
                'birth_date' => '1993-02-11',
                'email' => 'lucia.espinoza@demo.test',
                'district' => 'Miraflores',
                'occupation' => 'Diseñadora',
                'referral_source' => 'Google',
                'guardian' => null,
                'dentist' => 'quispe',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Quiere blanqueamiento y revisar una restauración antigua.',
                    'current_illnesses' => null,
                    'current_medications' => 'Anticonceptivos orales.',
                    'conditions' => [],
                ],
                'findings' => [
                    self::tooth('implante_dental', 36, 'IMP', true),
                    self::tooth('corona', 36, 'CLM', true),
                    self::restoration(15, 'R', ['O', 'D'], true),
                    self::restoration(25, 'R', ['O'], true),
                    self::restoration(46, 'R', ['O', 'M'], false),
                    self::caries(17, 'CE', ['O']),
                    self::sealant(47, ['O'], true),
                    self::tooth('fosas_fisuras_profundas', 37, 'FFP'),
                ],
                'chart_notes' => [
                    'Implante en 36 con corona libre de metal en buen estado.',
                    'Restauración 46 con brecha marginal. Paciente interesada en estética.',
                ],
                'visits' => [
                    [-25, 'completed', 'Evaluación estética'],
                    [8, 'scheduled', 'Cambio de restauración 46'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'plan', 'body' => 'Se propone cambio de restauración 46, resina en 17 y blanqueamiento posterior. Paciente revisará el presupuesto.', 'teeth' => [46, 17], 'dx' => [['K02.0', 'definitive', [17]]]],
                ],
                'plan' => [
                    'title' => 'Estética y operatoria',
                    'items' => [['EST-BLA', '1', '0', null], ['OPE-CAMB', '1', '0', '46-OM'], ['OPE-RS', '1', '0', '17-O']],
                    'flow' => 'draft',
                    'done' => [],
                    'payments' => [],
                ],
                'recalls' => [
                    ['reason' => 'implant_review', 'status' => 'pending', 'months' => 4, 'priority' => 'normal', 'note' => 'Control anual del implante 36.'],
                ],
            ],
            [
                'dni' => '99990008',
                'first_names' => 'Pedro Pablo',
                'paternal_surname' => 'Condori',
                'maternal_surname' => 'Apaza',
                'sex' => 'male',
                'birth_date' => '1966-04-25',
                'email' => 'pedro.condori@demo.test',
                'district' => 'Ate',
                'occupation' => 'Taxista',
                'referral_source' => 'Volante',
                'guardian' => null,
                'dentist' => 'salazar',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Dientes flojos y sangrado de encías.',
                    'current_illnesses' => 'Diabetes tipo 2.',
                    'current_medications' => 'Glibenclamida 5 mg.',
                    'conditions' => ['diabetes'],
                    'smoker' => true,
                ],
                'findings' => [
                    self::tooth('movilidad_patologica', 31, 'M2'),
                    self::tooth('movilidad_patologica', 41, 'M2'),
                    self::tooth('movilidad_patologica', 32, 'M1'),
                    self::tooth('movilidad_patologica', 42, 'M1'),
                    self::tooth('remanente_radicular', 26, 'RR'),
                    self::tooth('pieza_ausente', 16, 'DEX'),
                    self::tooth('pieza_ausente', 36, 'DEX'),
                    self::tooth('pieza_ausente', 46, 'DEX'),
                    self::tooth('fractura', 11),
                    self::tooth('tratamiento_conductos', 22, 'TC', false),
                    self::restoration(37, 'AM', ['O'], false),
                    self::caries(47, 'CD', ['O', 'D']),
                ],
                'chart_notes' => [
                    'Fumador de 10 cigarrillos al día. Diabético con control irregular.',
                    'Movilidad en incisivos inferiores. Endodoncia 22 con lesión periapical.',
                ],
                'visits' => [
                    [-58, 'completed', 'Evaluación general'],
                    [-42, 'completed', 'Profilaxis'],
                    [-28, 'no_show', 'Exodoncia remanente 26'],
                    [-9, 'completed', 'Exodoncia remanente 26'],
                    [6, 'confirmed', 'Retratamiento pieza 22'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Gingivitis crónica con sangrado al sondaje. Remanente radicular 26. Necrosis pulpar en 22 con endodoncia previa fallida.', 'teeth' => [26, 22], 'dx' => [['K05.1', 'definitive', null], ['K08.3', 'definitive', [26]], ['K04.1', 'presumptive', [22]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Profilaxis y destartraje supragingival. Se enseña técnica de cepillado de Bass.', 'teeth' => null, 'dx' => []],
                    ['visit' => 3, 'kind' => 'evolution', 'body' => 'Exodoncia de remanente radicular 26 sin complicaciones. Indicaciones postoperatorias por escrito.', 'teeth' => [26], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Tratamiento periodontal y quirúrgico',
                    'items' => [['PRE-PRO', '1', '0', null], ['CIR-EXO-RR', '1', '0', '26'], ['END-RET', '1', '0', '22'], ['OPE-RC', '1', '0', '47-OD'], ['RX-PAN', '1', '0', null]],
                    'flow' => 'accepted',
                    'done' => [4, 0, 1, 3],
                    'payments' => [['fraction' => 'half', 'method' => 'transfer'], ['fraction' => 'third', 'method' => 'yape']],
                ],
                'recalls' => [
                    ['reason' => 'hygiene', 'status' => 'no_answer', 'months' => 3, 'priority' => 'high', 'note' => 'Control periodontal trimestral.'],
                    ['reason' => 'treatment_followup', 'status' => 'contacted_scheduled', 'months' => 0, 'priority' => 'normal', 'note' => 'Continuar con retratamiento 22.'],
                ],
            ],
            [
                'dni' => '99990009',
                'first_names' => 'Ana María',
                'paternal_surname' => 'Ccahuana',
                'maternal_surname' => 'Huillca',
                'sex' => 'female',
                'birth_date' => '1999-12-05',
                'email' => 'ana.ccahuana@demo.test',
                'district' => 'Breña',
                'occupation' => 'Estudiante universitaria',
                'referral_source' => 'TikTok',
                'guardian' => null,
                'dentist' => 'quispe',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Revisión general; usa placa removible.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::arch('aparato_ortodontico_removible', 'upper', true),
                    self::caries(14, 'CE', ['M']),
                    self::caries(24, 'CE', ['D']),
                    self::sealant(37, ['O'], false),
                    self::tooth('pieza_ausente', 18, 'DNE'),
                    self::tooth('pieza_ausente', 28, 'DNE'),
                ],
                'chart_notes' => [
                    'Usa placa removible superior de contención.',
                    'Sellante 37 parcialmente desprendido.',
                ],
                'visits' => [
                    [-18, 'completed', 'Evaluación general'],
                    [-4, 'cancelled', 'Cruce con examen de la universidad'],
                    [10, 'scheduled', 'Resinas 14 y 24'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries de esmalte interproximal en 14 y 24 detectadas con radiografía de aleta de mordida.', 'teeth' => [14, 24], 'dx' => [['K02.0', 'definitive', [14, 24]]]],
                ],
                'plan' => [
                    'title' => 'Operatoria preventiva',
                    'items' => [['OPE-RS', '1', '0', '14-M'], ['OPE-RS', '1', '0', '24-D'], ['PRE-SEL', '1', '0', '37-O']],
                    'flow' => 'sent',
                    'done' => [],
                    'payments' => [],
                ],
                'recalls' => [
                    ['reason' => 'ortho_review', 'status' => 'cancelled', 'months' => 2, 'priority' => 'normal', 'note' => 'Terminó tratamiento con otro especialista'],
                ],
            ],
            [
                'dni' => '99990010',
                'first_names' => 'Santiago Nicolás',
                'paternal_surname' => 'Rivera',
                'maternal_surname' => 'Campos',
                'sex' => 'male',
                'birth_date' => '2014-06-21',
                'email' => 'miriam.campos@demo.test',
                'district' => 'Chorrillos',
                'occupation' => 'Escolar',
                'referral_source' => 'Recomendación',
                'guardian' => ['name' => 'Miriam Campos Díaz', 'dni' => '99990110', 'relationship' => 'Madre', 'phone' => '900000110'],
                'dentist' => 'quispe',
                'dentition' => 'mixed',
                'history' => [
                    'reason_for_visit' => 'Muela de leche que no se cae y diente roto jugando fútbol.',
                    'current_illnesses' => 'Asma leve.',
                    'current_medications' => 'Salbutamol inhalador a demanda.',
                    'conditions' => ['respiratory'],
                ],
                'findings' => [
                    self::tooth('pieza_en_erupcion', 15),
                    self::tooth('pieza_en_erupcion', 25),
                    self::tooth('extraccion_indicada', 55, 'EX'),
                    self::sealant(16, ['O'], true),
                    self::sealant(26, ['O'], true),
                    self::sealant(36, ['O'], false),
                    self::caries(46, 'CD', ['O']),
                    self::tooth('fractura', 21),
                ],
                'chart_notes' => [
                    'Asma leve: traer inhalador a cada cita.',
                    'Persistencia de 55 con 15 en erupción. Fractura de esmalte en 21 por traumatismo deportivo.',
                ],
                'visits' => [
                    [-33, 'completed', 'Evaluación odontopediátrica'],
                    [-11, 'completed', 'Exodoncia pieza 55'],
                    [16, 'scheduled', 'Resina pieza 46'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries de dentina en 46. Persistencia de decidua 55. Fractura de esmalte en 21 sin compromiso pulpar.', 'teeth' => [46, 55, 21], 'dx' => [['K02.1', 'definitive', [46]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Exodoncia de 55 con anestesia tópica e infiltrativa. Hemostasia correcta.', 'teeth' => [55], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Plan integral dentición mixta',
                    'items' => [['CIR-EXO', '1', '0', '55'], ['OPE-RC', '1', '0', '46-O'], ['PRE-SEL', '1', '0', '36-O'], ['OPE-RS', '1', '0', '21-M']],
                    'flow' => 'accepted',
                    'done' => [0],
                    'payments' => [['fraction' => 'half', 'method' => 'plin']],
                ],
                'recalls' => [
                    ['reason' => 'hygiene', 'status' => 'pending', 'months' => 3, 'priority' => 'normal', 'note' => 'Profilaxis y control de erupción.'],
                ],
            ],
            [
                'dni' => '99990011',
                'first_names' => 'Gabriela Isabel',
                'paternal_surname' => 'Morales',
                'maternal_surname' => 'Benites',
                'sex' => 'female',
                'birth_date' => '1988-09-17',
                'email' => 'gabriela.morales@demo.test',
                'district' => 'Jesús María',
                'occupation' => 'Abogada',
                'referral_source' => 'Google',
                'guardian' => null,
                'dentist' => 'salazar',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Puente fijo con mal olor y desgaste dental.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                    'bruxism' => true,
                ],
                'findings' => [
                    self::range('protesis_parcial_fija', 14, 16, false),
                    self::tooth('pieza_ausente', 15, 'DEX'),
                    self::tooth('corona_temporal', 24, 'CT'),
                    self::tooth('tratamiento_conductos', 24, 'TC', true),
                    self::tooth('superficie_desgastada', 13, 'DES'),
                    self::tooth('superficie_desgastada', 23, 'DES'),
                    self::tooth('superficie_desgastada', 33, 'DES'),
                    self::tooth('superficie_desgastada', 43, 'DES'),
                    self::restoration(36, 'IE', ['O'], true),
                    self::restoration(46, 'IM', ['O'], true),
                ],
                'chart_notes' => [
                    'Bruxismo nocturno: se recomienda placa de relajación.',
                    'Puente 14-16 con filtración en pilar 16. Corona temporal en 24 tras endodoncia.',
                ],
                'visits' => [
                    [-38, 'completed', 'Evaluación de puente fijo'],
                    [-6, 'completed', 'Retiro de puente y provisionales'],
                    [4, 'confirmed', 'Prueba de estructura metálica'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Puente fijo 14-16 desadaptado con caries secundaria en pilar 16. Desgaste en caninos por bruxismo.', 'teeth' => [14, 16], 'dx' => [['K02.1', 'definitive', [16]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Retiro de puente fijo, preparación de pilares y cementado de provisionales acrílicos.', 'teeth' => [14, 16], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Prótesis fija superior',
                    'items' => [['PRO-PFJ', '1', '0', '14'], ['PRO-PFJ', '1', '0', '15'], ['PRO-PFJ', '1', '0', '16'], ['PRO-COR', '1', '0', '24']],
                    'flow' => 'accepted',
                    'done' => [],
                    'payments' => [['fraction' => 'half', 'method' => 'card']],
                ],
                'recalls' => [
                    ['reason' => 'post_op', 'status' => 'contacted_scheduled', 'months' => 0, 'priority' => 'normal', 'note' => 'Control de provisionales.'],
                ],
            ],
            [
                'dni' => '99990012',
                'first_names' => 'Luis Fernando',
                'paternal_surname' => 'Sánchez',
                'maternal_surname' => 'Ramos',
                'sex' => 'male',
                'birth_date' => '1979-01-29',
                'email' => 'luis.sanchez@demo.test',
                'district' => 'La Molina',
                'occupation' => 'Ingeniero civil',
                'referral_source' => 'Convenio empresa',
                'guardian' => null,
                'dentist' => 'quispe',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Sensibilidad al frío en molares superiores.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'conditions' => [],
                ],
                'findings' => [
                    self::caries(16, 'CD', ['O', 'M']),
                    self::caries(17, 'CD', ['O']),
                    self::caries(27, 'CE', ['O']),
                    self::restoration(26, 'R', ['O'], true),
                    self::restoration(36, 'AM', ['O', 'D', 'V'], true),
                    self::restoration(46, 'AM', ['O'], false),
                    self::tooth('tratamiento_conductos', 37, 'TC', true),
                    self::tooth('corona', 37, 'CMC', true),
                    self::tooth('pieza_ausente', 48, 'DEX'),
                    self::tooth('pieza_ausente', 38, 'DNE'),
                ],
                'chart_notes' => [
                    'Sensibilidad dentinaria en sector superior derecho.',
                    'Amalgama 46 fracturada en reborde marginal.',
                ],
                'visits' => [
                    [-48, 'completed', 'Evaluación general'],
                    [-26, 'completed', 'Resina pieza 16'],
                    [-13, 'completed', 'Resina pieza 17'],
                    [18, 'scheduled', 'Cambio de amalgama 46'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries de dentina en 16 y 17, de esmalte en 27. Amalgama 46 fracturada.', 'teeth' => [16, 17, 27, 46], 'dx' => [['K02.1', 'definitive', [16, 17]], ['K02.0', 'definitive', [27]]]],
                    ['visit' => 1, 'kind' => 'evolution', 'body' => 'Resina compuesta en 16 caras oclusal y mesial. Ajuste oclusal con papel articular.', 'teeth' => [16], 'dx' => []],
                    ['visit' => 2, 'kind' => 'evolution', 'body' => 'Resina compuesta en 17 cara oclusal. Sensibilidad disminuyó desde la cita anterior.', 'teeth' => [17], 'dx' => []],
                ],
                'plan' => [
                    'title' => 'Operatoria superior y cambio de amalgama',
                    'items' => [['OPE-RC', '1', '0', '16-OM'], ['OPE-RC', '1', '0', '17-O'], ['OPE-RS', '1', '0', '27-O'], ['OPE-CAMB', '1', '0', '46-O']],
                    'flow' => 'accepted',
                    'done' => [0, 1],
                    'payments' => [['fraction' => 'full', 'method' => 'transfer']],
                ],
                'recalls' => [
                    ['reason' => 'checkup', 'status' => 'pending', 'months' => 6, 'priority' => 'low', 'note' => 'Control semestral.'],
                    ['reason' => 'hygiene', 'status' => 'done', 'months' => -1, 'priority' => 'normal', 'note' => 'Profilaxis realizada.'],
                ],
            ],
            [
                'dni' => '99990013',
                'first_names' => 'Camila Valeria',
                'paternal_surname' => 'Herrera',
                'maternal_surname' => 'Soto',
                'sex' => 'female',
                'birth_date' => '2017-10-03',
                'email' => 'patricia.soto@demo.test',
                'district' => 'Pueblo Libre',
                'occupation' => 'Escolar',
                'referral_source' => 'Recomendación',
                'guardian' => ['name' => 'Patricia Soto Medina', 'dni' => '99990113', 'relationship' => 'Madre', 'phone' => '900000113'],
                'dentist' => 'quispe',
                'dentition' => 'mixed',
                'history' => [
                    'reason_for_visit' => 'Dolor en muela de leche al comer dulces.',
                    'current_illnesses' => null,
                    'current_medications' => null,
                    'allergies' => 'Ibuprofeno (urticaria).',
                    'has_allergies' => true,
                    'conditions' => [],
                ],
                'findings' => [
                    self::caries(74, 'CD', ['O']),
                    self::caries(84, 'CD', ['O', 'D']),
                    self::caries(85, 'CDP', ['O']),
                    self::tooth('pulpotomia', 75, 'PP', false),
                    self::sealant(36, ['O'], true),
                    self::sealant(46, ['O'], true),
                    self::tooth('fosas_fisuras_profundas', 16, 'FFP'),
                    self::tooth('fosas_fisuras_profundas', 26, 'FFP'),
                    self::provisional(64, ['O']),
                ],
                'chart_notes' => [
                    'Alergia a ibuprofeno: usar paracetamol como analgésico.',
                    'Pulpotomía 75 con fístula; evaluar pulpectomía o exodoncia.',
                ],
                'visits' => [
                    [-27, 'completed', 'Evaluación odontopediátrica'],
                    [-5, 'no_show', 'Sellantes superiores'],
                    [11, 'scheduled', 'Pulpotomía pieza 85'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Caries con compromiso pulpar en 85, caries de dentina en 74 y 84. Fístula vestibular en 75.', 'teeth' => [85, 74, 84, 75], 'dx' => [['K04.0', 'presumptive', [85]], ['K02.1', 'definitive', [74, 84]]]],
                ],
                'plan' => [
                    'title' => 'Tratamiento odontopediátrico',
                    'items' => [['PRE-SEL', '1', '0', '16-O'], ['PRE-SEL', '1', '0', '26-O'], ['END-PUL', '1', '0', '85'], ['OPE-RC', '1', '0', '74-O'], ['OPE-RC', '1', '0', '84-OD']],
                    'flow' => 'accepted',
                    'done' => [0],
                    'payments' => [['fraction' => 'third', 'method' => 'yape']],
                ],
                'recalls' => [
                    ['reason' => 'hygiene', 'status' => 'pending', 'months' => 4, 'priority' => 'normal', 'note' => 'Profilaxis y flúor.'],
                ],
            ],
            [
                'dni' => '99990014',
                'first_names' => 'Héctor Manuel',
                'paternal_surname' => 'Vílchez',
                'maternal_surname' => 'Luna',
                'sex' => 'male',
                'birth_date' => '1952-03-08',
                'email' => 'hector.vilchez@demo.test',
                'district' => 'Rímac',
                'occupation' => 'Jubilado',
                'referral_source' => 'Recomendación',
                'guardian' => null,
                'dentist' => 'salazar',
                'dentition' => 'adult',
                'history' => [
                    'reason_for_visit' => 'Prótesis total inferior suelta.',
                    'current_illnesses' => 'Fibrilación auricular.',
                    'current_medications' => 'Warfarina 5 mg.',
                    'conditions' => ['cardiovascular', 'coagulation'],
                    'takes_anticoagulants' => true,
                ],
                'findings' => [
                    self::arch('edentulo_total', 'lower'),
                    self::arch('protesis_completa', 'lower', false),
                    self::range('protesis_parcial_removible', 15, 25, true),
                    self::tooth('pieza_ausente', 16, 'DEX'),
                    self::tooth('pieza_ausente', 26, 'DEX'),
                    self::tooth('remanente_radicular', 17, 'RR'),
                    self::tooth('superficie_desgastada', 13, 'DES'),
                    self::tooth('superficie_desgastada', 23, 'DES'),
                    self::tooth('corona', 27, 'CM', true),
                    self::tooth('movilidad_patologica', 12, 'M3'),
                    self::tooth('extraccion_indicada', 12, 'EX'),
                ],
                'chart_notes' => [
                    'Anticoagulado con warfarina: pedir INR antes de exodoncias.',
                    'Prótesis completa inferior desadaptada con reabsorción del reborde.',
                ],
                'visits' => [
                    [-30, 'completed', 'Evaluación de prótesis total'],
                    [20, 'scheduled', 'Exodoncia pieza 12'],
                ],
                'notes' => [
                    ['visit' => 0, 'kind' => 'diagnosis', 'body' => 'Edéntulo inferior con prótesis desadaptada. Movilidad grado 3 en 12 con indicación de exodoncia. Remanente radicular 17.', 'teeth' => [12, 17], 'dx' => [['K08.3', 'definitive', [17]], ['K08.1', 'definitive', null]]],
                ],
                'plan' => [
                    'title' => 'Prótesis total inferior y exodoncias',
                    'items' => [['PRO-PTO', '1', '0', null], ['CIR-EXO', '1', '0', '12'], ['CIR-EXO-RR', '1', '0', '17']],
                    'flow' => 'confirmed',
                    'done' => [],
                    'payments' => [],
                ],
                'recalls' => [
                    ['reason' => 'post_op', 'status' => 'pending', 'months' => 2, 'priority' => 'high', 'note' => 'Control tras exodoncias (paciente anticoagulado).'],
                ],
            ],
        ];
    }

    /** @param  list<string>  $surfaces */
    private static function caries(int $tooth, string $abbreviation, array $surfaces): array
    {
        return ['finding_code' => 'lesion_caries', 'tooth' => $tooth, 'surfaces' => $surfaces, 'abbreviation' => $abbreviation, 'condition' => null];
    }

    /** @param  list<string>  $surfaces */
    private static function restoration(int $tooth, string $abbreviation, array $surfaces, bool $good): array
    {
        return ['finding_code' => 'restauracion_definitiva', 'tooth' => $tooth, 'surfaces' => $surfaces, 'abbreviation' => $abbreviation, 'condition' => $good ? 'good' : 'bad'];
    }

    /** @param  list<string>  $surfaces */
    private static function sealant(int $tooth, array $surfaces, bool $good): array
    {
        return ['finding_code' => 'sellantes', 'tooth' => $tooth, 'surfaces' => $surfaces, 'abbreviation' => 'S', 'condition' => $good ? 'good' : 'bad'];
    }

    /** @param  list<string>  $surfaces */
    private static function provisional(int $tooth, array $surfaces): array
    {
        return ['finding_code' => 'restauracion_temporal', 'tooth' => $tooth, 'surfaces' => $surfaces, 'abbreviation' => null, 'condition' => null];
    }

    private static function tooth(string $code, int $tooth, ?string $abbreviation = null, ?bool $good = null): array
    {
        return ['finding_code' => $code, 'tooth' => $tooth, 'abbreviation' => $abbreviation, 'condition' => $good === null ? null : ($good ? 'good' : 'bad')];
    }

    private static function range(string $code, int $from, int $to, bool $good): array
    {
        return ['finding_code' => $code, 'tooth' => $from, 'tooth_to' => $to, 'abbreviation' => null, 'condition' => $good ? 'good' : 'bad'];
    }

    private static function arch(string $code, string $arch, ?bool $good = null): array
    {
        return ['finding_code' => $code, 'arch' => $arch, 'abbreviation' => null, 'condition' => $good === null ? null : ($good ? 'good' : 'bad')];
    }

    private static function between(string $code, int $a, int $b): array
    {
        return ['finding_code' => $code, 'tooth' => $a, 'tooth_to' => $b, 'abbreviation' => null, 'condition' => null];
    }
}
