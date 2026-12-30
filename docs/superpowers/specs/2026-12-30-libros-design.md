# Libros: tipo de contenido propio

**Estado:** aprobado por el usuario el 2026-12-30. **Repos:** plugin (`feat/libros`) y tema (`feat/libros`).

## Para qué

Los libros de FLACSO Uruguay son hoy entradas comunes: cada una guarda sus datos de otra manera, varias no muestran quién firma y una tiene la descarga rota. Con un tipo propio, cada libro se carga con los mismos campos y se ve igual.

## Qué hay hoy (medido el 2026-12-30)

- 9 entradas en la categoría Libros (id 9), de 2018 a 2024, con direcciones en la raíz del sitio.
- Dos listados: `/categoria/publicaciones/libros/` (enlazado desde el sitio) y la página `/libros/` (id 21946). El plan maestro ya lo anotaba como PC11.
- 7 entradas enlazan directo a un PDF propio. La 418 solo tiene un `goo.gl` que termina en 404, aunque el PDF existe (adjunto 391). La 594 tiene un enlace bueno y otro `goo.gl` roto. La 3300 no tiene PDF: lleva a `publicaciones.flacso.edu.uy`.
- Los 9 libros tienen responsables, casi siempre compiladoras o coordinadoras. En 3 entradas ese dato solo está dentro del PDF.
- WordPress ya generó la imagen de la primera página de 7 de los 8 PDF comprobados.

## Decisiones del usuario (2026-12-30)

1. Autores: obligatorio, uno o más.
2. Cada autor es una persona de Equipo o un nombre libre, con rol: autoría, compilación o coordinación.
3. Otros datos: portada, resumen, año e ISBN.
4. Dirección: listado en `/libros/` y ficha en `/libros/<nombre>/`. La categoría redirige.
5. PDF de descarga libre, sin formulario.
6. Cada libro necesita un PDF o un enlace externo (puede tener los dos).
7. Las 9 entradas se copian como borradores y cada una redirige a su libro cuando este se publica.
8. antislop durante el trabajo.
9. Ampliación pedida durante la implementación: editorial, edición, lugar, páginas, idioma, formato, programa académico, créditos («Edición, corrección y diseño») y palabras clave. Coordinación y autoría van por separado, y las autoras no tienen por qué estar en Equipo.

Con la ampliación:
- todos esos datos son texto opcional; los créditos llevan una línea por función («Diseño: Nombre»);
- el listado y el encabezado de la ficha nombran a quienes coordinan o compilan, y si no hay, a los autores; la ficha lista además al resto en «Autoría»;
- la ficha usa nombres neutros: Coordinación, Compilación, Autoría.

## Enfoques

- **Elegido: módulo propio con el patrón de Convenios.** Tipo `libro`, campos obligatorios al publicar y 301 desde la entrada de origen. Ya funciona en producción.
- **Campos extra en las entradas de la categoría Libros.** Menos código, pero las direcciones siguen en la raíz y no se puede exigir nada sin afectar a Novedades.
- **Convertir las entradas en libros, sin copiar.** No deja duplicados, pero volver atrás exige restaurar un respaldo y la redirección queda librada a la adivinanza de WordPress.

## Plugin: `modules/libros/`

- Tipo `libro`: `public`, `has_archive` y `rewrite.slug` = `libros`, soporta título, editor, imagen y revisiones. Sin `show_in_rest`: usa el editor clásico, porque con el de bloques los campos se guardan después de publicar y la validación llegaría antes que los datos.
- Metadatos: `_flacso_libro_autores` (lista ordenada de `{docente_id, nombre, rol}`), `_flacso_libro_pdf_id`, `_flacso_libro_enlace`, `_flacso_libro_anio`, `_flacso_libro_isbn` y uno por cada dato de texto, `_flacso_libro_source_post_id`. En la entrada de origen: `_flacso_libro_migrated_id`.
- El título es el título de WordPress, el resumen es el editor y la portada es la imagen destacada.
- Validación al publicar (también desde edición rápida o programada): título, un autor, y PDF o enlace. Si falta algo, queda en borrador con un aviso que dice qué falta. El PDF tiene que ser un adjunto `application/pdf`.
- Un autor de Equipo guarda también su nombre: si su perfil se despublica, el libro sigue mostrando el nombre, sin enlace.
- Funciones de lectura para el tema: firma del libro («A y B (comps.)»), tabla de datos, tapa (imagen destacada, si no la primera página del PDF, si no ninguna) y listado por año descendente y título.
- Redirecciones:
  - entrada de origen a su libro: 301, solo si el libro está publicado;
  - categoría Libros a `/libros/`: 301, solo si hay algún libro publicado;
  - `/libros/` sin ningún libro publicado: 302 a la categoría. Así, instalar el plugin antes de publicar los libros no deja una página vacía.
- Menú del administrador: Libros, en «Contenido del sitio».
- El enlace por defecto de la portada está en el tema y pasa a `/libros/`. Si hay uno guardado en producción, sigue funcionando por la redirección.

## Tema

- `archive-libro.php`: encabezado compartido (`page-header`, variante clara) y grilla de tapas con título, autores y año. Un solo enlace por libro. Estado vacío.
- `single-libro.php`: encabezado, tapa con «Descargar PDF (peso)» o «Leer en línea», autores (con enlace a su perfil si son de Equipo), resumen y datos bibliográficos. Los datos vacíos no se muestran.
- `assets/css/libros.css`: solo variables de Kadence. Las tapas se ven enteras, con su proporción.
- Sin JavaScript ni buscador: son 9 libros.
- Si el plugin está desactivado no hay tipo `libro`, así que estas plantillas no se usan.

Maqueta: `_archivo/maqueta-libros-2026-12-30/maqueta-libros.html` en el workspace.

## Migración: `scripts/migrar-libros.php`

Con WP-CLI y simulacro por defecto, como `migrar-slugs-convenios.php`. Crea los 9 libros como borradores con título, autores, año, ISBN y PDF tomados de los créditos de cada PDF. El resumen es el texto de la entrada sin botones ni imágenes. No modifica las entradas, salvo el metadato que las une a su libro. Ejecutarlo dos veces no duplica. La portada sale del PDF, salvo en la 594, la 1914 y la 3300, que usan la imagen ya cargada.

## Fuera de alcance

Panel `/wp-flacso-admin`, API REST de libros, informes y otras publicaciones, buscador o filtros, libros en los perfiles de Equipo, formulario previo a la descarga.

## Pruebas

Matriz de casos por comportamiento: autores (Equipo, libre, ambos, vacío, perfil despublicado, rol inválido, orden), publicación (cada faltante por separado y combinados, borrador, programada, edición rápida, sin nonce o sin permiso), PDF de otro tipo o inexistente, año inválido, tapa, orden del listado, las tres redirecciones en sus dos estados, y migración repetida. En el tema: escape, datos ausentes, encabezados, un `main` y colores solo de Kadence. No se prueba en WordPress real antes de instalar, porque el usuario pidió no usar Docker.

## Puesta en producción (cada paso con OK del usuario)

1. Instalar tema y después plugin.
2. Migración: simulacro, revisión, aplicar. Quedan borradores.
3. Revisar los 9 borradores y publicarlos juntos.
4. Pasar a borrador la página `/libros/` (id 21946), que el listado nuevo reemplaza.
5. Vaciar la caché y comprobar las 11 direcciones viejas y el sitemap.

Vuelta atrás: pasar los libros a borrador. Las entradas y la categoría vuelven a responder como antes; la página 21946 se republica.
