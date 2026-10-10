# Guía de construcción v2 — DentiFlow (referencia del 2.º sistema)

> **Origen:** `referencia/guia_prompts_cursor_claude_v2.pptx` (40 diapositivas, octubre 2026).  
> **Relación con la auditoría UX:** mismo producto de referencia que `informe-funcionalidades-saas-demo.md` (capturas); esta guía añade **stack propuesto, design system, modelo de datos, 17 prompts ordenados** y **reglas odontograma NTS 188** (reunión odontólogo 7 oct 2026).  
> **Proyecto Perú (este repo):** implementar en **Laravel 12 + Livewire + MySQL**, no en Next/Supabase. Los prompts son especificación funcional/técnica **traducible**, no stack obligatorio.

---

## 1. Qué es este documento

| Pieza | Contenido |
|-------|-----------|
| Parte 0 (slides 2–5) | Stack DentiFlow, tokens CSS, **13 tablas** centradas en `paciente` |
| Prompts 0–11 (slides 5–39) | Criterios de aceptación por módulo; texto íntegro en **`prompts-v2.md`** |
| Odontograma 6A–6F | Catálogo **38 hallazgos NTS 188**, modos de marcado, reglas CE/CD, QA-01…14 |
| Slide 40 | Flujo de trabajo Cursor/Claude (plan → agent → verificar → commit) |

Nombre de trabajo en la guía: **DentiFlow**. En producto propio: usar marca propia (reglas de originalidad del pptx).

---

## 2. Traducción de stack → Laravel (COMPARTIDO)

| Capa en el pptx | En este repo |
|-----------------|--------------|
| Next.js 15 App Router | Rutas web Laravel + layouts Blade |
| Server Actions | Livewire actions / FormRequest + Services |
| Supabase Auth + RLS | Session + `clinic_id` global scope + Policies |
| Postgres + vistas SQL | MySQL + queries Eloquent / vistas DB si hace falta |
| TanStack Query | Livewire `wire:poll` o eventos; caché Laravel donde aplique |
| react-hook-form + zod | Livewire validation / FormRequest |
| Recharts | Chart.js o Livewire + Alpine (ligero) |
| @react-pdf/renderer | `barryvdh/laravel-dompdf` |
| next-themes | Tailwind `dark:` + preferencia en sesión/localStorage |
| PWA Serwist | Manifest + service worker opcional Fase 3 |
| Vitest + Playwright | **Pest** + Playwright/Dusk si se automatiza UI |
| wa.me + plantillas | Servicio `WhatsAppLinkService` + tabla `message_templates` |
| Zustand odontograma | Alpine/Livewire state + persistencia al Guardar |
| `minsa_hallazgos.json` | Seeder `catalogo_minsa` + JSON en `database/data/` |

---

## 3. Design system (tokens del CSS público de referencia)

Usar como **referencia visual** en Tailwind (`tailwind.config` / `@theme`):

| Token | Claro | Uso |
|-------|-------|-----|
| `--bg` | `#EEF1F6` | Fondo app |
| `--card` | `#FFFFFF` | Tarjetas |
| `--ink` / `--mute` | `#0E1320` / `#616A79` | Texto |
| `--rail` | `#0E1217` | Barra lateral |
| `--accent` | `#0E7490` | Teal MINSA-like |
| `--btn-bg` | `#1E293B` | Botón primario claro |
| `--danger` / `--ok` | `#C0271F` / `#16694E` | Estados |

**Tipografía:** Inter (UI), Plus Jakarta Sans (títulos), Space Grotesk (KPIs, horas).  
**Radios:** 8 / 10 / 12 / 16 px. **Breakpoints:** 560, 760, **900** (sidebar → bottom bar).  
**Oscuro:** `--bg #0B0E12`, `--card #161C23`, acento `#4CC5DE` (como informe UX).

---

## 4. Modelo de datos (resumen)

Todas las tablas con `clinic_id` (equivalente RLS). Entidad central: **paciente**.

```
clinica ─┬─ usuario (rol, color, pin_hash, acceso_clinico)
         ├─ lista_precio ─ servicio (modo_cobro, duración)
         ├─ plantilla_mensaje
         └─ paciente ─┬─ ficha_clinica (antecedentes[], ihos json)
                      ├─ cita (estado, tipo paciente|evento)
                      ├─ contacto_log (avisos 0/20/65)
                      ├─ odontograma ─ hallazgo → catalogo_minsa
                      ├─ presupuesto ─ tratamiento
                      └─ pago
```

**Notas Perú:**

- `catalogo_minsa`: **38** hallazgos NTS **188-MINSA/DGIESP-2022** en la guía (el informe UX citaba ~67 en UI demo — tratar 38+extras como fuente normativa acordada en v2).
- `pin_hash` + cookie usuario 12 h: equivalente a PIN por estación de trabajo.
- Métodos pago: efectivo, Yape, Plin, transferencia, tarjeta (alineado Perú).

Detalle de columnas: slide 5 / Prompt 0 en `prompts-v2.md`.

---

## 5. Orden de construcción (11 módulos + Prompt 0)

| # | Módulo | Prompt | Rutas / componentes Laravel (orientativo) |
|---|--------|--------|-------------------------------------------|
| 0 | Arranque, tokens, migraciones | 0 | Proyecto F1-01, seed catálogo MINSA |
| 1 | Layout, rail, tema | 1 | `layouts/app`, navegación, dark mode |
| 2 | Clínica + usuario + PIN | 2 | Auth dos niveles, `can()`, viendo como |
| 3 | Inicio / tablero | 3 | `Livewire\Dashboard\Home` |
| 4 | Pacientes directorio + alta | 4 | `PatientIndex`, `PatientCreate` |
| 5 | Ficha + historial + IHOS | 5 | `PatientShow`, registrar atención |
| 6A–F | Odontograma | 6A–6F | Ver §6; tests Pest QA-01…14 |
| 7 | Agenda + cumpleaños | 7 | FullCalendar + cumpleaños |
| 8 | Seguimiento (CRM) | 8 | Cola 0/20/65, 4 pestañas |
| 9 | Finanzas, caja, dashboard | 9 | KPIs, planes con candado |
| 10 | Ajustes | 10 | Servicios, usuarios, plantillas, horario |
| 11 | Móvil + PWA | 11 | Responsive <900px |

---

## 6. Odontograma — reglas de negocio (prioridad alta)

Fuente normativa citada: **NTS N° 188-MINSA/DGIESP-2022** (Anexo pág. 22).

### 6.1 Catálogo y color

- Solo **azul** `#1C4FD1` y **rojo** `#C0271F` (NTS 5.12–5.13).
- Grupos: siempre azul (18) · azul/rojo según estado (12) · siempre rojo (8).
- Seed desde `minsa_hallazgos.json` (pendiente subir al repo; generar en F1-10).

### 6.2 Modos de marcado (6C)

- **Por pieza:** un clic, sin doble clic.
- **Por zona:** varias caras + Listo.
- **Entre piezas:** transposición 2 toques (36↔37), diastema, aparato fijo 2 toques (13–23).
- **Lápiz:** trazo asociado a pieza; debe llegar al presupuesto (QA-01).

### 6.3 Reglas automáticas (6D)

| Regla | Comportamiento |
|-------|----------------|
| Caries por caras | 1 cara → CE; 2+ → CD; MB/CDP manual |
| Mal estado | Todo en rojo |
| Endodoncia TC/PC | Raíz roja si mal/indicada |
| Extracción indicada | Extra clínica → aspa roja; hecha → DEX |
| RR | Sigla + **5 caras** corona en rojo |

### 6.4 Presupuesto (6E)

- Sugerencias desde hallazgos mal estado.
- `subtotal = cantidad × precio_unitario`; agrupar CD multi-pieza.
- Selector pieza guarda **número FDI** (48 no 45 — QA-02).
- PDF con checkbox incluir odontograma.

### 6.5 QA obligatorio (6F)

14 casos documentados en slide 28–29; reproducir en **Pest/Playwright** al implementar F1-10/F1-11. Checklist humano odontólogo: QA-01 a QA-07.

---

## 7. Seguimiento y mensajería

- Vista/regla SQL: avisos **día 0, 20, 65** desde `proximo_control` y `contacto_log`.
- Cuatro pestañas: recordatorios, reactivar 6+ meses, presupuestos ~3 meses, post-atención.
- Variables plantilla: `{paciente}`, `{clinica}`, `{cuando}`, `{servicio}`, `{doctor}`, `{enlace}`.
- Badge barra lateral = conteo pestaña 1 (Prompt 1).

---

## 8. Pendientes compartidos (pptx slide 40 + informe UX)

Capturar antes de prompts “finales” en producción:

- Formulario completo de cita, registrar atención, registrar pago, estado de cuenta.
- Gastos, reportes, seguros, pantalla login/PIN completa.
- **No documentar** (ocultos en demo): avisos campanita, IA, chat interno.

---

## 9. Cómo usan esto Cursor y Claude

1. Leer **`matriz-funcionalidades-unificada.md`** para fase (MVP vs 2).
2. Para UI: `informe-funcionalidades-saas-demo.md` (capturas) + tokens §3 aquí.
3. Para odontograma/presupuesto/CRM: **`prompts-v2.md`** (criterios de aceptación literales).
4. Al implementar: sustituir nombres DentiFlow por los del producto; **no** importar código Next/Supabase.

---

## 10. Archivos en el repo

| Archivo | Rol |
|---------|-----|
| `referencia/guia_prompts_cursor_claude_v2.pptx` | Fuente con capturas y prompts |
| `docs/referencia/prompts-v2.md` | Texto de prompts extraído (máquina) |
| `docs/referencia/informe-funcionalidades-saas-demo.md` | Misma app, enfoque UX |
| `docs/referencia/_build_prompts_v2.py` | Regenerar `prompts-v2.md` si actualizas el pptx |
