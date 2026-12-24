# API académica final

Base: `/wp-json/flacso/v1`.

## Entidades

| Entidad | Colección | Detalle |
|---|---|---|
| ProgramaAcademico | `/programas-academicos` | `/programas-academicos/{id}` |
| OfertaAcademica | `/ofertas` | `/ofertas/{id}` |
| Cohorte | `/cohortes` | `/cohortes/{id}` |
| Seminario | `/seminarios` | `/seminarios/{id}` |
| Edicion | `/ediciones` | `/ediciones/{id}` |
| TablaPrecio | `/tablas-precio` | `/tablas-precio/{id}` |

Todas las colecciones aceptan `GET` y `POST`. Los recursos aceptan `GET`,
`PUT|PATCH` y `DELETE`. La lectura publicada es pública. Las escrituras exigen
los mismos permisos que wp-admin para cada tipo: crear, editar esa ficha, publicar
(también al pasar un borrador a `publish` o `private`) o borrar. Gestión web solo
modifica las ofertas y los seminarios que tiene asignados, con sus cohortes y ediciones.
Los borradores aparecen solo para quien puede editarlos; `X-WP-Total` puede contar
borradores que no se devuelven. `/tablas-precio` y `correo_oferta` solo se entregan a quien
puede editarlos; el contacto público es `correo`. `DELETE` envía a papelera y sólo borra definitivamente con
`?force=true`.

Los campos que no se envían en `PUT|PATCH` se conservan. Enviar `""`, `null` o `[]`
vacía el campo. Un valor inválido (fecha inexistente, estado o modalidad fuera de la
lista, número negativo) responde 400 `invalid_field` con `data.field` y, si la lista es
cerrada, `data.allowed`; en ese caso no se guarda ningún cambio.

Las colecciones aceptan `per_page` (máximo efectivo 200), `page`, `parent_id`, `search` y
`estado_publicacion`. Un parámetro con tipo o valor inválido responde 400.

Además de los campos de cada entidad se puede enviar `slug` e `imagen_id` (ID de una imagen
de la biblioteca; `0` la quita). Las fichas devuelven `imagen_id` y `modificado` (UTC). Cada
escritura devuelve `campos_ignorados`: las claves enviadas que no se guardaron.

Las colecciones temporales aceptan `parent_id`:

- `/cohortes?parent_id={oferta_id}`
- `/ediciones?parent_id={seminario_id}`

## Catálogo de preinscripción (v1)

`GET /wp-json/flacso/v1/preinscripciones`

Devuelve el catálogo de destinos académicos (cohortes y ediciones de seminarios) tanto abiertos como cerrados, con su configuración efectiva de formulario, revisiones canónicas (`configRevision`), orientaciones/menciones y enlaces asociados.

- Acceso público de solo lectura (sin autenticación requerida para GET), con `Cache-Control: public, max-age=60`.
- Los correos de notificación (`notificationEmail`, `notificationEmails`, tomados del "Correo de la Oferta Académica") **no son públicos**: sólo se incluyen cuando el portal envía `Authorization: Bearer <FLACSO_PREINSCRIPCIONES_CATALOG_TOKEN>` (constante en `wp-config.php`, mínimo 32 caracteres). Esa respuesta usa `Cache-Control: private, no-store`. Un token inválido, o enviado sin la constante configurada, recibe `401`.
- El correo de contacto de la oferta es público, pero no forma parte de este catálogo.
- `link_preinscripcion` se conserva en `urls.legacyRegistration` para permitir coexistencia y reversibilidad durante el rollout.

`link_preinscripcion` se carga en cada Cohorte o Edicion y debe apuntar
a `https://preinscripciones.flacso.edu.uy`. El plugin no presume una estructura
de ruta, no contiene formularios locales ni selección de flujo.

## Carga de datos

Los datos transformados localmente se cargan por `POST` en este orden:

1. programas académicos;
2. tablas de precios;
3. seminarios;
4. ofertas académicas;
5. ediciones de seminario;
6. cohortes;
7. relación `seminarios` de las ofertas mediante `PATCH` cuando ya se conocen
   todos los IDs de WordPress.

En una edición, `fecha_inicio` es obligatoria (400 `required_start_date`) y no
puede repetirse en el mismo seminario (409 `duplicate_edition`). `anio` y
`nombre` se calculan desde esa fecha: un `anio` enviado se ignora.

Los `POST` de creación no deben enviar `id`. WordPress asigna IDs totalmente
nuevos y cada respuesta devuelve el ID creado. El proceso local mantiene una
tabla temporal `clave_de_origen → id_nuevo`, y usa esos IDs nuevos al cargar
padres, precios, docentes y relaciones. Esa clave de origen no se persiste en
WordPress.

No existe un endpoint que interprete el esquema anterior ni un requisito de
conservar sus IDs.
