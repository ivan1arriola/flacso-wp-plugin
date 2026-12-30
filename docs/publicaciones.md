# Publicaciones académicas

Tipo de contenido `publicacion`. Los datos están en este plugin (`modules/publicaciones/`) y las plantillas en `flacso-theme-kadence` (`archive-publicacion.php` y `single-publicacion.php`).

| Archivo | Contenido |
|---|---|
| `class-flacso-publicaciones-campos.php` | Esquema de los campos. Para agregar uno alcanza con sumarlo ahí: la API, el saneo y la pantalla salen de esa tabla |
| `class-flacso-publicaciones.php` | Tipo, taxonomías, índice de búsqueda, validación de la API y redirecciones |
| `class-flacso-publicaciones-catalogo.php` | Consulta del catálogo, datos que muestra el tema y Schema.org |
| `class-flacso-publicaciones-admin.php` | Pantalla de carga, requisitos para publicar y columnas |

## Datos

Todos los metadatos llevan el prefijo `_flacso_publicacion_`.

- Un valor: `subtitulo`, `anio_publicacion`, `mes_publicacion`, `edicion`, `isbn`, `issn`, `doi`, `lugar_publicacion`, `paginas`, `idioma` (lista de códigos), `tiraje`, `deposito_legal`, `licencia`, `derechos_autor`, `referencia_bibliografica`, `proyecto_origen`, `concurso_origen`, `anio_concurso`.
- Listas ordenadas: `participantes`, `instituciones`, `recursos`, `contenidos`.
- Una fila por relación: `programas_asociados`, `ofertas_asociadas` (ofertas y seminarios).
- Calculados al guardar, no se editan: `orden` (año) e `indice` (texto del buscador, sin tildes).
- De la migración: `origen` en la ficha y `migrated_id` en la entrada.

Título, reseña, extracto y portada son los de WordPress. Taxonomías: `tipo_publicacion`, `area_publicacion` y `palabra_clave`. No tienen página propia: el catálogo filtrado cumple esa función.

ISBN, ISSN y DOI se guardan solo si son válidos. Si una persona tiene perfil publicado en Equipo, su nombre lleva enlace. No hace falta que lo tenga.

## API

`/wp-json/wp/v2/publicacion`, con los campos en `meta`. Escribir exige poder editar la publicación. Un ISBN, ISSN, DOI o año inválido responde 400.

La API no controla los requisitos de publicación (título y una persona o institución). El editor de bloques publica por la API y envía estos campos después, así que el control se hace en ese segundo guardado. Quien publique solo por la API tiene que cuidar esos datos.

## Catálogo

`/publicaciones/?buscar=&tipo=&area=&anio=&programa=`. Tipo y área usan el slug del término; programa, su id. Orden: año descendente, título e id. Doce por página.

El buscador recorre metadatos con `LIKE`. Alcanza para cientos de publicaciones. Con miles conviene una tabla propia.

## Buscadores

Rank Math genera título, descripción, dirección canónica y Open Graph. El módulo cambia su `Article` por `Book`, `ScholarlyArticle` o `CreativeWork`, y activa el sitemap `publicacion-sitemap.xml`. Se puede apagar en los ajustes de Rank Math.

## Puesta en producción

Cada paso necesita autorización.

1. Instalar el tema y después el plugin. Entrar una vez a wp-admin: ahí se crean las direcciones y los términos.
2. Subir el PDF de la Antología a la biblioteca de medios y anotar su id.
3. Copiar `scripts/migrar-publicaciones.php` y `scripts/datos/publicaciones.json` al servidor, con la carpeta `datos` junto al script. Correr el simulacro y leer el informe:

   ```bash
   wp eval-file migrar-publicaciones.php antologia=<id>
   ```

4. Respaldar y aplicar. Sin un respaldo de las últimas 24 horas no aplica:

   ```bash
   wp db export /ruta/privada/respaldo.sql
   wp eval-file migrar-publicaciones.php apply antologia=<id> respaldo=/ruta/privada/respaldo.sql --user=<administrador>
   ```

5. Resolver los pendientes del informe y publicar los borradores.
6. En Rank Math, borrar la redirección de `/explotacion-sexual-hacia-ninas-ninos-y-adolescentes/` a `/libros/explotacion-sexual-hacia-ninas-ninos-y-adolescentes/`: al 30/12/2026 forma un bucle y esa entrada no se puede abrir.
   Pasar a borrador la página 52 (`/publicaciones/`, vacía). La página 21946 (`/libros/`) queda publicada, con `noindex` en Rank Math: la redirección al catálogo depende de ella. En borrador, WordPress podría llevar `/libros/` a `/libros-de-actas-congreso-flacso/`.
7. Vaciar la caché. Comprobar el catálogo, una ficha, una entrada vieja, `/categoria/publicaciones/libros/`, `/libros/` y el sitemap.

## Vuelta atrás

- Una obra: pasar su ficha a borrador. Su entrada vuelve a verse.
- Todo: pasar las fichas a borrador, republicar la página 52, quitar el `noindex` de la 21946 y vaciar la caché. La categoría y las entradas vuelven a responder solas.
- El código: reinstalar la versión anterior del plugin y del tema. Las fichas quedan guardadas en la base, sin mostrarse. Después, guardar Ajustes > Enlaces permanentes; hacerlo también si más tarde se reinstala la versión nueva.
- Migración interrumpida: borrar definitivamente (no a la papelera) el borrador a medio crear y repetir. El script lo detecta como posible duplicado y no lo completa.

Los 301 pueden quedar guardados en el navegador de quien ya los siguió.
