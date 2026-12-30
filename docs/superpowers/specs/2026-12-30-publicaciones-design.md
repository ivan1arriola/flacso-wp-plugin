# Publicaciones académicas: diseño

Reemplaza al diseño del tipo Libro de esta misma rama, que nunca se publicó ni se instaló. Parte del documento «Implementación del sistema de publicaciones académicas» que envió el usuario el 30/12/2026.

## Auditoría

- No existe un tipo `libro` en producción. Los libros son 9 entradas de la categoría `libros` (id 9), listadas en `/categoria/publicaciones/libros/` y repetidas en la página `/libros/` (id 21946).
- `/publicaciones/` es una página publicada y vacía (id 52). El listado del tipo nuevo ocupa esa dirección sin borrarla.
- El sitio no usa ACF. Los campos son metadatos nativos con pantallas propias.
- Se reutilizan `docente`, `programa-academico`, `oferta-academica`, `seminario` y `convenio`.
- Rank Math no suma tipos nuevos al sitemap: `convenio` y `programa-academico` hoy faltan. El módulo lo activa solo para `publicacion`.
- `area_tematica` fue una taxonomía de seminarios, ya retirada, y los comandos de limpieza académica borran sus relaciones. Por eso la nueva se llama `area_publicacion`.
- Candidatas fuera de la lista de diez: entradas 621, 607, 108, 8581 y 26793. Se informan, no se migran.

## Decisiones del usuario

1. Las entradas se copian como borradores y redirigen con 301 cuando se publica su ficha. Los originales no se tocan, salvo el metadato que los une.
2. Se migran las diez obras identificadas. Las otras candidatas quedan en el informe.
3. Para publicar hacen falta título y al menos una persona o institución. Si falta un recurso digital, se publica con un aviso.
4. Las personas no tienen que estar en Equipo.

## Enfoque

Módulo `modules/publicaciones` en el plugin (datos, administración, consulta, SEO) y plantillas en el tema. Se descartó un plugin aparte: necesitaría los mismos tipos, permisos y despliegue que este.

Un solo esquema (`FLACSO_Publicaciones_Campos`) describe cada campo. De ahí salen el registro en la API, el saneo y la pantalla de carga, para que no se desincronicen.

- Metadatos con prefijo `_flacso_publicacion_` y los identificadores del documento. Las listas (`participantes`, `instituciones`, `recursos`, `contenidos`) son un arreglo ordenado por campo. `programas_asociados` y `ofertas_asociadas` guardan una fila por relación, para poder filtrar por programa.
- Dos metadatos calculados al guardar: `_orden` (año) e `_indice` (texto de búsqueda sin tildes).
- El editor de bloques guarda los campos después de publicar. La validación corre en ese segundo guardado y el aviso llega al editor por JavaScript.
- Por la API, un ISBN, ISSN, DOI o año inválido responde 400. La API no controla los requisitos de publicación, porque no puede distinguir al editor de bloques de otro cliente.
- Catálogo en `/publicaciones/`: filtros por GET (`buscar`, `tipo`, `area`, `anio`, `programa`), 12 por página, sin JavaScript.
- Schema.org: `Book`, `ScholarlyArticle` o `CreativeWork` según el tipo, dentro del grafo de Rank Math, en lugar de su `Article`.

## Direcciones

| Antes | Después |
|---|---|
| Entrada de un libro | 301 a su ficha, cuando está publicada |
| `/categoria/publicaciones/libros/` y `/libros/` | 301 a `/publicaciones/?tipo=libro`, cuando hay libros publicados |
| `/publicaciones/` | Catálogo |

## Migración

`wp eval-file scripts/migrar-publicaciones.php` con simulacro por defecto; `apply --user=<admin>` escribe. Los datos están en `scripts/datos/publicaciones.json`, tomados de los créditos e índices de cada obra. Detecta duplicados por ISBN y por título normalizado, y no los fusiona. El informe lista lo migrado, lo omitido, lo pendiente por obra y las candidatas. La Antología no tiene entrada de origen: su PDF se sube antes a la biblioteca de medios y se indica con `antologia=<id>`.

Las relaciones con programas y ofertas se cargan solo cuando la obra las declara, y se buscan por su dirección exacta.

## Puesta en producción (cada paso necesita autorización)

1. Respaldo de la base de datos.
2. Tema y plugin.
3. Subir el PDF de la Antología.
4. Simulacro, revisar el informe, aplicar. Quedan diez borradores.
5. Revisar y publicar los borradores.
6. Pasar a borrador la página 52. La 21946 queda publicada con `noindex`: su redirección depende de ella.
7. Vaciar caché. Comprobar catálogo, fichas, direcciones viejas y sitemap.

Vuelta atrás: pasar las fichas a borrador. Las entradas y la categoría vuelven a responder. La página 52 se republica.

## Fuera de esta entrega

- El panel `/wp-flacso-admin/`.
- Migrar las cinco candidatas.
- Estadísticas de descargas.
