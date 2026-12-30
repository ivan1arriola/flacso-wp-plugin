# Panel propio, etapa 2: seminario, edición y posgrado

Continúa la [etapa 1](2026-12-30-panel-propio-etapa-1-design.md).

## Decisiones del dueño (30/12/2026)

- Seminario y edición se editan en una sola página, sin mezclarse: el seminario arriba, la edición abajo.
- Un solo botón de guardado, que dice qué bloque tiene cambios.
- Un seminario pertenece a un posgrado (nunca a otro seminario) o es un seminario libre.
- El que pertenece a un posgrado hereda su color, y el editor lo muestra.
- La cabecera dice el rol de la persona y «Cerrar sesión».

## Direcciones

- `/seminarios/{id}/` abre la edición más reciente; `?edicion={id}` o `?edicion=nueva` elige otra. Una edición de otro seminario responde 404.
- `/ediciones/{id}/` y `/ediciones/nueva/?seminario={id}` redirigen ahí. Una edición sin seminario válido conserva su formulario, para corregirla.

## Guardado

Cada bloque envía solo lo que cambió a su dirección de la API. Antes de enviar se validan ambos y se comprueba que nadie los haya guardado. Primero va el seminario y después la edición. Si la edición falla, el seminario no se vuelve a enviar y lo escrito sigue en pantalla. Una edición nueva sin tocar no se crea.

## Posgrado y color

La lista `seminarios` de cada oferta es la única fuente. `oferta_academica_id` del seminario se calcula desde ella; al cambiarlo, el seminario sale de la lista anterior y entra al final de la nueva, con su carácter y sus créditos. Hace falta permiso sobre los dos posgrados. Un seminario que no está en ninguna lista es un seminario libre.

El color es el principal de la oferta. No se copia al seminario: si cambia el de la oferta, cambia el de sus seminarios. El sitio lo muestra desde el tema.

## Textos del formato anterior

El panel lee los datos `_seminario_*` que nunca se guardaron en el formato vigente y lo avisa. Se escriben recién cuando se guarda el seminario.

## Fuera de alcance

Crear seminarios y enviarlos a la papelera siguen en wp-admin.
