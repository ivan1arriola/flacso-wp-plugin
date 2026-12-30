/* Pantalla de carga de publicaciones: filas repetibles, archivos y avisos en el editor de bloques. */
(function () {
    var textos = window.flacsoPublicaciones;
    var siguiente = Date.now();

    document.addEventListener('click', function (e) {
        var boton = e.target.closest('.flacso-pub button');
        if (!boton) return;
        var seccion = boton.closest('[data-pub-seccion]');
        var fila = boton.closest('[data-pub-fila]');
        var datos = boton.dataset;

        if ('pubAgregar' in datos) {
            var plantilla = document.createElement('template');
            // Cada fila nueva lleva un índice propio; el orden lo da su lugar en la página.
            plantilla.innerHTML = seccion.querySelector('template').innerHTML.replace(/__i__/g, String(siguiente++));
            var nueva = plantilla.content.firstElementChild;
            seccion.querySelector('[data-pub-filas]').appendChild(nueva);
            nueva.querySelector('input:not([type="hidden"]), select').focus();
        } else if ('pubQuitar' in datos) {
            fila.remove();
            seccion.querySelector('[data-pub-agregar]').focus();
        } else if ('pubMover' in datos) {
            var vecina = datos.pubMover === '1' ? fila.nextElementSibling : fila.previousElementSibling;
            if (vecina) {
                vecina.insertAdjacentElement(datos.pubMover === '1' ? 'afterend' : 'beforebegin', fila);
                boton.focus();
            }
        } else if ('pubVaciar' in datos) {
            var grupo = boton.closest('.flacso-pub-archivo');
            grupo.querySelector('input').value = '';
            grupo.querySelector('[data-pub-archivo]').textContent = textos.vacio;
        } else if ('pubElegir' in datos) {
            var destino = boton.closest('.flacso-pub-archivo');
            var marco = wp.media({ title: textos.elegir, multiple: false, library: datos.pubElegir ? { type: datos.pubElegir } : {} });
            marco.on('select', function () {
                var archivo = marco.state().get('selection').first().toJSON();
                destino.querySelector('input').value = archivo.id;
                destino.querySelector('[data-pub-archivo]').textContent = archivo.filename;
            });
            marco.open();
        }
    });

    // El editor de bloques no muestra los avisos de WordPress: se piden cuando termina de guardar estos campos.
    if (!window.wp || !wp.data || !wp.data.select('core/edit-post')) return;
    var guardando = false;
    function avisos() {
        var editor = wp.data.select('core/editor');
        var cuerpo = new URLSearchParams({ action: 'flacso_publicacion_avisos', _ajax_nonce: textos.nonce, id: editor.getCurrentPostId() });
        fetch(textos.ajax, { method: 'POST', credentials: 'same-origin', body: cuerpo }).then(function (r) { return r.json(); }).then(function (r) {
            if (!r.success || !r.data.mensaje) return;
            // Si volvió a borrador, el editor todavía muestra el estado anterior.
            var cambio = r.data.estado !== editor.getCurrentPostAttribute('status');
            wp.data.dispatch('core/notices').createWarningNotice(r.data.mensaje, {
                id: 'flacso-publicacion',
                actions: cambio ? [{ label: textos.recargar, url: window.location.href }] : []
            });
        });
    }
    wp.data.subscribe(function () {
        var ahora = wp.data.select('core/edit-post').isSavingMetaBoxes();
        if (guardando && !ahora) avisos();
        guardando = ahora;
    });
})();
