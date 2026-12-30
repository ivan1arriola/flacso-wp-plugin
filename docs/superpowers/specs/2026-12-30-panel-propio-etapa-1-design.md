# Panel propio en /wp-flacso-admin: etapa 1

**Estado:** diseño y boceto aprobados por la persona usuaria el 2026-12-30. El diseño visual y el prototipo se aprueban por separado.

## Intención

Tener un panel dedicado al contenido propio de FLACSO, con interfaz independiente de `wp-admin`, y sacar carga al panel nativo.

## Decisiones de la persona usuaria (2026-12-30)

- El panel es algo separado de `wp-admin`, no un alias ni un marco sobre sus pantallas.
- Se accede con usuarios de WordPress.
- Los roles se mantienen simples: solo **Administrador** y **Editor**. Se crearán más si hacen falta.

## Enfoques

| Enfoque | Resultado |
|---|---|
| Dentro del plugin, con interfaz propia sobre la API académica | **Propuesto.** Misma sesión y permisos, un solo despliegue |
| Aplicación aparte | Descartado: otro inicio de sesión y otro despliegue; el Editor externo ya se retiró |
| Pantallas de `wp-admin` con otro marco | Descartado: mantiene la dependencia. `/editor` lo hizo y se revirtió (06b2c93) |

## Alcance de la etapa 1

- Inicio: próximos comienzos, preinscripciones abiertas y datos incompletos.
- Listado con búsqueda de ofertas y de seminarios. Cada uno abre su ficha con sus cohortes o ediciones.
- Alta y edición de cohortes y ediciones, con apertura y cierre de preinscripción.

Fuera de esta etapa: formularios de ofertas, seminarios, programas y tablas de precio; enviar a la papelera; cambios en el menú nativo. Cohortes y ediciones no tienen entrada propia en ese menú, así que el alivio empieza en la etapa 2.

## Acceso

- Entran quienes tienen el rol `administrator` o `editor`. Ambos ven lo mismo en esta etapa.
- También entra `gestion_web`, por decisión de la persona usuaria posterior a la instalación (2026-12-30). Ve y edita solo las ofertas y seminarios que tiene asignados, con sus cohortes y ediciones.
- Los demás usuarios con sesión reciben un 403 con un enlace al sitio.
- Sin sesión se va al login y se vuelve a la página pedida.
- `gestion_web` y `administracion_contenido` **no se borran ni se modifican**: puede haber personas que los usen y seguirían trabajando en `wp-admin`. No se comprobó cuántas hay.
- Cuando en la etapa 2 se quiten entradas del menú nativo, solo se ocultan a Administrador y Editor.
- La API mantiene su propio control de permisos en cada guardado.

## Direcciones

`/wp-flacso-admin/` y, debajo: `ofertas/`, `ofertas/{id}/`, `seminarios/`, `seminarios/{id}/`, `cohortes/{id}/`, `cohortes/nueva/?oferta={id}`, `ediciones/{id}/`, `ediciones/nueva/?seminario={id}`.

Se resuelven por ruta en `template_redirect` antes de `redirect_canonical`, como `FLACSO_Legacy_Redirects`. No usa reglas de reescritura, así que no hay que regenerarlas ni pueden chocar con otras. Toda respuesta lleva `noindex`, `nocache_headers()` y `DONOTCACHEPAGE`. `admin.php?page=flacso-panel` no cambia.

## Construcción

- Un módulo nuevo del plugin genera las páginas en PHP, sin tema ni marco de `wp-admin`, con una hoja de estilos y un archivo JavaScript propios. Sin dependencias nuevas.
- Lee con `FLACSO_Academic_Repository` y guarda con `/wp-json/flacso/v1/cohortes` y `/ediciones`. No se duplican reglas de guardado.
- La preinscripción usa las acciones existentes de `FLACSO_Preinscription_Ajax_Handlers`. Abrir una cohorte o edición cierra las demás de la misma oferta o seminario, y la confirmación lo dice.

## Paridad con los formularios actuales

| Campo | Cohorte | Edición |
|---|---|---|
| Oferta o seminario, estado, modalidad, tabla de precios, fecha de inicio | API | API |
| Número, precisión de la fecha, año de inicio | API | no aplica |
| Fecha de fin | no se muestra hoy | API |
| Instancias presenciales, descripción de cursada, calendario | API | no aplica |
| Información extra para la carta y su vencimiento | API, con el editor de texto de WordPress | no aplica |
| Equipos de la cohorte (`equipos`) | **Falta en la API: se agrega** | no aplica |
| Gratuito, docentes y su orden, coordinación, encuentros sincrónicos | no aplica | API |
| Mostrar en formularios, cierre de inscripción, descuento, requisitos | no aplica | API |

Reglas que hoy aplica el formulario y no la API, y que hay que conservar:

- Si una cohorte tiene fecha y no año de inicio, el año sale de la fecha.
- Solo puede coordinar una edición quien integra sus docentes.
- Un encuentro sin fecha se descarta en silencio: el panel debe avisarlo antes de guardar.
- `link_preinscripcion` de la edición no se envía, para conservar el valor existente.

## Errores y edición simultánea

- Se envían solo los campos modificados.
- Un error de la API se muestra junto al campo y no se pierde lo escrito.
- Al salir con cambios sin guardar, el navegador avisa.
- Si otra persona guardó mientras tanto (cambió `modificado`), se avisa y no se pisa su versión.
- Si la sesión vence, se avisa y lo escrito queda en pantalla.

## Pruebas

Matriz de rutas por sesión y rol; paridad de campos entre formulario y API; guardado de `equipos`; cada regla de la sección de paridad; conflicto de edición. Cada prueba se ve fallar antes del arreglo. No se levanta WordPress en Docker: la revisión visual usa páginas generadas con datos de prueba, y queda pendiente comprobar el panel con una sesión real.

## Proceso de interfaz

Boceto, diseño visual y prototipo se aprueban por separado, según el framework de diseño de FLACSO. Requisitos: teclado, WCAG 2.2 AA, estados vacío, de carga y de error, y uso cómodo en el teléfono.

## Riesgos

- Omitir un campo o una regla del formulario actual. Lo cubre la tabla de paridad con su prueba.
- Mantener dos formularios hasta retirar el viejo.
- El código de `gestion_web` permite publicar cohortes y ediciones y crear fichas de personas, y su especificación del 2026-10-09 dice que no. No se corrige aquí.

## Ajuste visual (2026-12-30)

La persona usuaria rechazó la primera versión publicada: no se veían los límites de los componentes. Reemplaza lo que diga el diseño visual inicial sobre fondos y separadores: la página es gris, y cada bloque (mes, resumen, filtros, tabla, sección del formulario) es un panel blanco con borde y encabezado. El primer comienzo ya no se muestra más grande que los demás.
