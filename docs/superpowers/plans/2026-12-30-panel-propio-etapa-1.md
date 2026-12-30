# Panel propio, etapa 1: plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** gestionar cohortes y ediciones en `/wp-flacso-admin/`, sin depender de la interfaz de `wp-admin`.

**Architecture:** el módulo `modules/panel` resuelve la dirección en `template_redirect` y genera la página completa en PHP. Lee con `FLACSO_Academic_Repository`; el navegador guarda en `flacso/v1` y usa las acciones ajax de preinscripción que ya existen.

**Tech Stack:** PHP 8.3, JavaScript sin dependencias, pruebas PHP sueltas en `tests/` y prueba de cliente con Node como `tests/meta-tracking-client-test.js`.

**Spec:** `docs/superpowers/specs/2026-12-30-panel-propio-etapa-1-design.md`

## Global Constraints

- Entran solo los roles `administrator` y `editor`. `gestion_web` y `administracion_contenido` no se modifican.
- `admin.php?page=flacso-panel` y los formularios actuales no cambian.
- Toda respuesta del panel lleva `noindex`, `nocache_headers()` y `DONOTCACHEPAGE`.
- Se envían solo los campos modificados. Nunca se envía `link_preinscripcion`.
- Sin dependencias nuevas, sin tocar `.github/`, sin push a `main`, sin merge, sin instalar en producción.
- WCAG 2.2 AA, uso completo con teclado, objetivos de 44 px, sin raya larga en los textos de la interfaz.
- Las tareas 3 a 6 empiezan cuando la persona usuaria apruebe el diseño visual.

## Review Focus

1. Registro inexistente, en la papelera o de otro tipo (`/cohortes/{id de una oferta}/`): 404 dentro del panel. Tarea 3.
2. Error de la API sin `data.field`, respuesta que no es JSON o corte de red: aviso general y lo escrito queda en pantalla. Tarea 5.
3. Doble clic en «Guardar» al crear: una sola cohorte. Tarea 5.
4. Campo vaciado a propósito (fecha de fin, equipos): se envía vacío, no se omite. Tarea 5.
5. Docente o tabla de precios guardados que ya no están publicados: se siguen mostrando y no se pierden al guardar otro campo. Tarea 4.

---

### Task 1: Rutas y acceso (hecha)

**Files:** `modules/panel/includes/class-panel-router.php`, `tests/panel-router-test.php`

**Produces:** `FLACSO_Panel_Router::BASE`, `match(string $path): ?array{view:string,id:int}`, `can_access(WP_User $user): bool`, `authorize(): ?array`. Vistas: `inicio`, `ofertas`, `oferta`, `seminarios`, `seminario`, `cohorte`, `edicion`; `''` es 404.

- [x] Prueba de rutas, roles, login con regreso, 403, 404 y caché.

### Task 2: `equipos` en la API de cohortes (hecha)

**Files:** `class-academic-repositories.php`, `class-cohorte.php`, `class-academic-api.php`, `tests/cohort-equipos-api-test.php`, `tests/academic-api-permissions-test.php`

**Produces:** `equipos: [{nombre, descripcion, importancia: '1'|'2'|'3', docentes: [{id, rol, correo?}]}]`. El `correo` por integrante solo llega a quien puede editar la cohorte. `[]` borra los equipos.

- [x] Prueba de guardado, saneamiento, rechazo sin pérdida y privacidad.

### Task 3: Marco, inicio, listados y fichas

**Files:**
- Create: `modules/panel/init.php`, `modules/panel/includes/class-panel-data.php`, `modules/panel/includes/class-panel-page.php`, `modules/panel/templates/{layout,inicio,listado,ficha,no-encontrado}.php`, `modules/panel/assets/panel.css`
- Modify: `flacso-uruguay.php` (`load_module('panel')` al final de `load_modules()`)
- Test: `tests/panel-data-test.php`, `tests/panel-page-test.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `FLACSO_Panel_Data::home(): array{proximos:array,abiertas:array,incompletos:array}`; `::parents(string $entity): array` con `entity` `ofertas|seminarios`; `::record(string $entity, int $id): ?array`; `::children(string $entity, int $parent_id): array` con `entity` `cohortes|ediciones`, más reciente primero; `FLACSO_Panel_Page::init(): void` y `::maybe_render(): void` en `template_redirect` prioridad 0.

- [ ] **Step 1:** pruebas de datos que fallan: `proximos` solo trae fechas desde hoy (`America/Montevideo`), en orden y con su oferta o seminario; `abiertas` solo las de `preinscripcion_habilitada`; `incompletos` nombra el dato que falta (sin fecha de inicio, sin tabla de precios y no gratuita, edición próxima sin docentes); `record('cohortes', <id de una oferta>)`, papelera e inexistente dan `null`.
- [ ] **Step 2:** `php tests/panel-data-test.php`, falla por clase inexistente.
- [ ] **Step 3:** implementar `FLACSO_Panel_Data` sobre `FLACSO_Academic_Repository::list()` y `to_array()`.
- [ ] **Step 4:** pruebas de página que fallan: `<html lang="es">`, `<meta name="robots" content="noindex, nofollow">`, un solo `h1`, `aria-current="page"` en la sección actual, textos escapados con un título `<script>`, estado vacío con acción, vista `''` y registro inexistente con 404.
- [ ] **Step 5:** plantillas y estilos según el diseño visual aprobado; `php tests/panel-page-test.php` pasa.
- [ ] **Step 6:** commit.

### Task 4: Formularios de cohorte y edición

**Files:**
- Create: `modules/panel/includes/class-panel-forms.php`, `modules/panel/templates/formulario.php`
- Test: `tests/panel-forms-test.php`

**Interfaces:**
- Consumes: `FLACSO_Panel_Data::record()`.
- Produces: `FLACSO_Panel_Forms::fields(string $entity): array<string,array{label:string,type:string,section:string}>`; cada control lleva `data-field="<clave de la API>"` y su error `id="error-<clave>"`.

- [ ] **Step 1:** prueba de paridad que falla: las claves de `fields('cohortes')` son `definitions()['cohortes']['fields']` menos `fecha_fin`, `anio_fin`, `preinscripcion_habilitada`; las de `fields('ediciones')` son las de su definición menos `anio`, `link_preinscripcion`, `preinscripcion_habilitada`. Un campo nuevo en la API obliga a decidir aquí.
- [ ] **Step 2:** pruebas que fallan: el docente o la tabla de precios guardados y no publicados siguen elegidos con «(no publicado)»; `mostrar_en_formulario` sin valor aparece marcado; el alta exige `?oferta=` o `?seminario=` válido y si falta da 404.
- [ ] **Step 3:** implementar. `carta_info_extra_html` usa `wp_editor()`; los scripts salen con `wp_print_footer_scripts()`, sin `wp_enqueue_scripts`, para no cargar el tema.
- [ ] **Step 4:** `php tests/panel-forms-test.php` pasa; commit.

### Task 5: Guardado en el navegador

**Files:**
- Create: `modules/panel/assets/panel.js`
- Test: `tests/panel-client-test.js`

**Interfaces:**
- Consumes: `data-field`, `error-<clave>` y `window.flacsoPanel = {rest, ajax, restNonce, preinscripcionNonce, entidad, id, modificado}`.
- Produces: `changedFields(before, after)`, `validate(entity, values)`, `mapError(status, body)`, exportadas también con `module.exports` para la prueba.

- [ ] **Step 1:** pruebas que fallan:
  - `changedFields` devuelve solo lo distinto, incluye los vaciados y compara equipos, docentes y encuentros por contenido y orden.
  - `validate`: con `fecha_inicio: '2027-04-07'` y sin año agrega `anio_inicio: 2027`; un coordinador fuera de `docentes` es error de `coordinacion_academica`; un encuentro con hora y sin fecha es error de `encuentros_sincronicos`; un grupo sin integrantes es error de `equipos`.
  - `mapError`: `data.field` va al campo; 401 o `rest_cookie_invalid_nonce` avisa sesión vencida; 409 va a `numero` o `fecha_inicio`; sin JSON o sin red da el aviso general.
- [ ] **Step 2:** `node tests/panel-client-test.js` falla.
- [ ] **Step 3:** implementar. Antes de guardar se relee el registro y, si `modificado` cambió, se avisa y no se guarda. `// shortcut: queda una ventana de milisegundos entre leer y guardar, pasar el control a la API si hay conflictos reales`. El botón se desactiva mientras guarda. `beforeunload` solo con cambios pendientes.
- [ ] **Step 4:** preinscripción con `flacso_{abrir,cerrar}_preinscripcion_{cohorte,edicion}`, con confirmación en `<dialog>` que nombra la que se va a cerrar.
- [ ] **Step 5:** la prueba pasa; commit.

### Task 6: Prototipo, verificación y entrega

- [ ] **Step 1:** generar las páginas con datos de prueba y revisarlas en el navegador: teclado, 375 px, 768 px y escritorio, consola sin errores, cada control accionado. Mostrar el prototipo a la persona usuaria.
- [ ] **Step 2:** mutar cada condición de rutas, validación y paridad, y comprobar que alguna prueba falla.
- [ ] **Step 3:** `python scripts/agent_check.py --diff` da `RESULTADO: [EXITO]`; toda la carpeta `tests/` pasa.
- [ ] **Step 4:** revisión independiente del diff completo y corrección de lo encontrado.
- [ ] **Step 5:** proponer la entrada de bitácora en el PR, abrir el PR y dejar escrito que falta probar con una sesión real antes de instalar.
