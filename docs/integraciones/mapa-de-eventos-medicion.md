# Mapa de eventos de medición (GA4 y Meta)

Qué evento sale de cada acción en `flacso.edu.uy`, con qué nombre llega a GA4 y a Meta, y qué cambió el 10/12/2026. Fuente: `includes/core/assets/ga4-events.js`, `includes/core/assets/meta-tracking.js` y `includes/core/class-flacso-ga4-measurement-protocol.php`. El portal de preinscripciones tiene sus propios eventos (`docs/ARQUITECTURA.md` de ese repositorio).

## Fecha de corte: 10/12/2026

| Acción de la persona | Hasta el 9/12/2026 | Desde el 10/12/2026 |
|---|---|---|
| Clic en «Preinscribirme» (cualquier `[data-flacso-preinscription-cta]`) | GA4: `preinscripcion_click` | GA4: **`begin_checkout`** con `cta_placement`; Meta: `InitiateCheckout` |
| Pide más información (formulario de consulta) | GA4: `generate_lead` | Igual (sin cambio) |
| Envía la preinscripción en el portal | `submit_application` | Igual (sin cambio, lo cuenta el servidor del portal) |

`preinscripcion_click` y `begin_checkout` son **la misma acción**. `generate_lead` **no** es su sucesor: mide la consulta de más información, que es una intención más débil. Mezclarlos en un mismo informe mezcla consultas con intención de preinscribirse.

El cambio salió con el commit `f04dce2` («CTA de preinscripción único»), que reemplazó los `onclick` inline por un único listener delegado.

## Eventos del sitio web

| Evento de GA4 | Origen (Meta) | Cuándo | Parámetros principales |
|---|---|---|---|
| `begin_checkout` | `InitiateCheckout` | clic en un CTA de preinscripción | `offer_code`, `offer_type`, `content_name`, `content_category`, `content_ids`, `cta_placement` |
| `generate_lead` | `Lead`, `Contact` | consulta de más información enviada | `content_name`, `content_category`, `offer_code`, `lead_type`, `form_type` |
| `submit_application` | `SubmitApplication` | preinscripción enviada (portal) | `offer_code`, `flacso_event_id` |
| `view_item` / `view_item_list` | `ViewContent` | ficha o listado de oferta o seminario | `offer_code`, `offer_type` |
| `view_offer_section` | `PreciosSectionView`, `CalendarioAcademicoSectionView`, `MallaCurricularSectionView`, `seminario_*_view` | sección de la ficha visible | `section` |
| `select_item` | `OfertaAcademicaClick` | clic en una oferta de un listado | |
| `convenio_click`, `seminario_click` | `ConvenioClick`, `SeminarioClick` | clic en convenio o seminario | |
| `form_view` | `InfoRequestFormView` | formulario de consulta visible | |
| `contact_click`, `file_download`, `form_start`, `form_submit_attempt`, `oferta_academica_click`, `offer_scroll`, `preinscripcion_step` | solo GA4 | ver `ga4-events.js` | |

## Quién envía qué

- `generate_lead` y `submit_application` se envían a GA4 **desde el servidor** (Measurement Protocol, `source_channel=server`) cuando están activos la API de conversiones y GA4 por servidor; el navegador no los repite para no duplicarlos. `generate_lead` por servidor rige desde el 26/11/2026 (commit `1b8b82a`).
- `begin_checkout` sale del navegador: lo espeja `meta-tracking.js` desde `InitiateCheckout`, y `ga4-events.js` lo envía de respaldo si ese script no está cargado.

## Alias `preinscripcion_click` (evaluación y decisión)

**Opciones evaluadas**

1. *No emitir nada y unir las series al informar*: sin riesgo en los datos, pero cada informe tiene que recordar la fecha de corte y una consulta que mezcle ambos nombres se rompe.
2. *Evento modificado o regla de evento en GA4*: sin cambios de código, pero no es retroactiva (solo sirve hacia adelante), vive fuera del repositorio y es fácil de perder.
3. **Alias emitido por el sitio (elegida)**: una línea de código, sirve hacia adelante y es reversible.

**Qué hace.** Mientras `legacyClickAlias` esté activo, cada clic en un CTA envía a GA4, además de `begin_checkout`, un `preinscripcion_click` con los mismos parámetros y `alias_of=begin_checkout`. **Solo a GA4**: Meta no recibe nada nuevo. Emite un solo par por clic aunque convivan los dos scripts.

**Costo.** Desde el 10/12 hay dos eventos por clic. Para no contar doble:
- Para la serie continua del clic, usar `preinscripcion_click` hasta el 9/12 y `begin_checkout` desde el 10/12 (o `preinscripcion_click` en todo el período, que ahora también existe).
- No sumar ambos eventos en un mismo informe después del corte, ni marcar el alias como evento clave.

**Cómo apagarlo.** Un filtro, sin tocar código del plugin:

```php
add_filter('flacso_ga4_preinscripcion_click_alias', '__return_false');
```

**Cuándo apagarlo.** Propuesta: revisar el 31/03/2027 y retirarlo cuando ya no haga falta comparar contra la serie anterior. Los datos ya registrados no se pierden al apagarlo.

## Pendiente

- Verificar en GA4 (API de datos) el volumen diario de `begin_checkout` con `cta_placement` desde el 10/12 frente a `preinscripcion_click` de los 7 días previos. No se pudo hacer desde el repositorio.
- Actualizar `docs/diseno/carta/especificacion.md` del tema `kadence-child-flacso`: todavía manda anotar `preinscripcion_click` antes de publicar; debe decir `begin_checkout` con `cta_placement`. Está en otro repositorio.
