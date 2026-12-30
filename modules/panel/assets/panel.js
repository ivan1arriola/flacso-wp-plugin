/* Panel propio: búsqueda en listados y guardado de cohortes y ediciones. */
(function (root) {
    'use strict';

    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const isEmpty = value => value === '' || (Array.isArray(value) && !value.length);

    /** Solo lo que cambió. Un campo vaciado también cambió: se envía vacío. */
    function changedFields(before, after) {
        return Object.fromEntries(Object.entries(after).filter(([key, value]) => !same(before[key], value)));
    }

    /** Un alta no envía los campos que quedaron vacíos. */
    function newFields(values) {
        return Object.fromEntries(Object.entries(values).filter(([, value]) => !isEmpty(value)));
    }

    /** Reglas que la API no aplica o que aplicaría descartando datos sin avisar. */
    function validate(entity, input) {
        const values = { ...input };
        const errors = {};
        const unknown = 'Elegí a la persona de la lista: escribí parte del nombre y seleccioná un resultado.';
        if (entity === 'cohortes') {
            if (!(Number(values.numero) >= 1)) errors.numero = 'Escribí un número de cohorte mayor que cero.';
            if (values.fecha_inicio && !values.anio_inicio) values.anio_inicio = values.fecha_inicio.slice(0, 4);
            for (const team of values.equipos || []) {
                if (!team.docentes.length) errors.equipos = `El grupo «${team.nombre || 'sin nombre'}» no tiene integrantes. Agregá al menos uno o quitá el grupo.`;
                if (team.docentes.some(member => !member.id)) errors.equipos = unknown;
            }
        } else {
            if (!values.fecha_inicio) errors.fecha_inicio = 'La fecha de inicio es obligatoria.';
            const teachers = values.docentes || [];
            if (teachers.includes(0)) errors.docentes = unknown;
            else if ((values.coordinacion_academica || []).some(id => !teachers.includes(id))) errors.docentes = 'Solo puede coordinar quien integra los docentes de la edición.';
            if ((values.encuentros_sincronicos || []).some(meeting => !meeting.fecha)) errors.encuentros_sincronicos = 'Hay un encuentro sin fecha. Completala o quitá el encuentro.';
        }
        if (values.fecha_inicio && values.fecha_fin && values.fecha_fin < values.fecha_inicio) errors.fecha_fin = 'La fecha de fin no puede ser anterior a la de inicio.';
        return { values, errors };
    }

    const FIELD_BY_CODE = {
        invalid_cohort_number: 'numero', duplicate_cohort_number: 'numero',
        required_start_date: 'fecha_inicio', duplicate_edition: 'fecha_inicio',
        invalid_date_range: 'fecha_fin', invalid_price_table: 'tabla_precio_id',
    };

    /** @returns {{type: 'field'|'session'|'general', field?: string, message: string}} */
    function mapError(status, body) {
        const code = (body && body.code) || '';
        const field = (body && body.data && body.data.field) || FIELD_BY_CODE[code];
        if (field) return { type: 'field', field, message: code === 'invalid_field' ? 'Este valor no es válido. Revisalo y volvé a guardar.' : body.message };
        if (status === 401 || code === 'rest_cookie_invalid_nonce') return { type: 'session', message: '' };
        if (status === 403) return { type: 'general', message: 'Tu usuario no tiene permiso para guardar este registro.' };
        if (status === 404) return { type: 'general', message: 'Este registro ya no existe. Puede que otra persona lo haya borrado.' };
        return { type: 'general', message: (body && body.message) || 'El sitio no respondió como se esperaba. Probá de nuevo en unos minutos.' };
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { changedFields, newFields, validate, mapError };
        return;
    }

    const byId = id => document.getElementById(id);

    /* Listados */
    const list = byId('listado');
    if (list) {
        const search = byId('buscar');
        const onlyOpen = byId('solo-abiertas');
        const plain = text => text.toLocaleLowerCase('es').normalize('NFD').replace(/\p{M}/gu, '');
        const rows = [...list.tBodies[0].rows].map(row => ({ row, text: plain(row.cells[0].textContent) }));
        const filter = () => {
            const wanted = plain(search.value.trim());
            let shown = 0;
            rows.forEach(({ row, text }) => {
                row.hidden = !text.includes(wanted) || (onlyOpen.checked && !row.hasAttribute('data-abierta'));
                shown += row.hidden ? 0 : 1;
            });
            byId('cuenta').textContent = shown === rows.length ? `${rows.length} en total` : `${shown} de ${rows.length}`;
            list.hidden = !shown;
            byId('nada').hidden = shown > 0;
        };
        onlyOpen.checked = new URLSearchParams(root.location.search).has('abiertas');
        search.addEventListener('input', filter);
        onlyOpen.addEventListener('change', filter);
        byId('limpiar').addEventListener('click', () => { search.value = ''; onlyOpen.checked = false; filter(); search.focus(); });
        filter();
        return;
    }

    const form = byId('formulario');
    if (!form) return;

    /* Formulario */
    const config = JSON.parse(byId('panel-config').textContent);
    const notice = byId('aviso');
    const state = byId('estado-guardado');
    const saveButton = byId('guardar');
    const personIds = new Map([...byId('personas').options].map(option => [option.value, Number(option.dataset.id)]));
    const savedKey = 'flacso-panel-guardado';
    let busy = false;
    let initial;

    const rowsOf = (name, scope = form) => [...scope.querySelector(`[data-lista="${name}"]`).children];
    const get = (row, key) => { const control = row.querySelector(`[data-k="${key}"]`); return control.type === 'checkbox' ? control.checked : control.value.trim(); };
    /** 0 si hay texto que no corresponde a nadie; null si está vacío. */
    const personId = row => { const label = get(row, 'persona'); return label === '' ? null : personIds.get(label) || 0; };

    const readers = {
        docentes: () => {
            const people = rowsOf('docentes').map(row => ({ id: personId(row), coordinates: get(row, 'coordina') })).filter(person => person.id !== null);
            return {
                docentes: [...new Set(people.map(person => person.id))],
                coordinacion_academica: [...new Set(people.filter(person => person.coordinates && person.id).map(person => person.id))],
            };
        },
        encuentros_sincronicos: () => ({
            encuentros_sincronicos: rowsOf('encuentros_sincronicos').map(row => {
                const meeting = Object.fromEntries(['fecha', 'hora_inicio', 'hora_fin', 'zona_horaria', 'titulo'].map(key => [key, get(row, key)]));
                if (!meeting.titulo) delete meeting.titulo;
                return meeting;
            }).filter(meeting => meeting.fecha || meeting.hora_inicio || meeting.hora_fin || meeting.titulo),
        }),
        equipos: () => ({
            equipos: rowsOf('equipos').map(group => ({
                nombre: get(group, 'nombre'), descripcion: get(group, 'descripcion'), importancia: get(group, 'importancia'),
                docentes: rowsOf('integrantes', group).map(row => {
                    const member = { id: personId(row), rol: get(row, 'rol') };
                    if (get(row, 'correo')) member.correo = get(row, 'correo');
                    if (get(row, 'carta')) member.carta = '1';
                    return member;
                }).filter(member => member.id !== null || member.rol || member.correo).map(member => ({ ...member, id: member.id || 0 })),
            })).filter(team => team.nombre || team.descripcion || team.docentes.length),
        }),
    };

    function collect() {
        const values = {};
        form.querySelectorAll('[data-field]').forEach(control => {
            values[control.dataset.field] = control.type === 'checkbox' ? control.checked : control.value;
        });
        form.querySelectorAll('[data-editor]').forEach(box => {
            const name = box.dataset.editor;
            const editor = root.tinymce && root.tinymce.get(name);
            // TinyMCE reescribe el HTML al cargarlo: sin cambios de la persona, vale el texto original.
            if (editor && !editor.isHidden() && editor.isDirty()) {
                editor.save();
                editor.setDirty(true);
            }
            values[name] = byId(name).value;
        });
        Object.keys(readers).forEach(name => { if (form.querySelector(`[data-lista="${name}"]`)) Object.assign(values, readers[name]()); });
        return values;
    }

    const isDirty = () => !same(initial, collect());
    function refreshState() {
        if (busy) return;
        const dirty = isDirty();
        state.textContent = dirty ? 'Cambios sin guardar' : 'Sin cambios';
        state.className = '';
        saveButton.disabled = !dirty;
    }

    function showNotice(title, text, links = []) {
        notice.replaceChildren();
        const heading = document.createElement('h2');
        heading.textContent = title;
        const paragraph = document.createElement('p');
        paragraph.textContent = text;
        notice.append(heading, paragraph, ...links);
        notice.hidden = false;
        notice.focus();
    }

    function link(text, href, external) {
        const anchor = document.createElement('a');
        anchor.textContent = text;
        anchor.href = href;
        if (external) { anchor.target = '_blank'; anchor.rel = 'noopener'; anchor.className = 'boton'; }
        return anchor;
    }

    const showSession = () => showNotice('Tu sesión venció', 'Iniciá sesión en otra pestaña y volvé a intentarlo desde esta. No cierres esta página: lo que escribiste sigue acá.', [link('Iniciar sesión en otra pestaña', root.location.href, true)]);

    const controlOf = field => {
        if (root.tinymce && root.tinymce.get(field)) return null;
        return byId(field);
    };

    function clearErrors() {
        notice.hidden = true;
        form.querySelectorAll('.falla').forEach(error => { error.hidden = true; error.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach(control => control.removeAttribute('aria-invalid'));
    }

    function showErrors(errors) {
        const links = Object.entries(errors).map(([field, message]) => {
            const error = byId(`error-${field}`);
            if (error) { error.textContent = message; error.hidden = false; }
            const control = controlOf(field);
            if (control && control.matches('input, select, textarea')) control.setAttribute('aria-invalid', 'true');
            const box = error && error.closest('.campo');
            const label = box && box.querySelector('label, .rotulo');
            const anchor = link(`${label ? label.textContent.trim() : field}: ${message}`, `#${field}`);
            anchor.addEventListener('click', event => {
                event.preventDefault();
                if (control) control.focus();
                else if (root.tinymce && root.tinymce.get(field)) root.tinymce.get(field).focus();
            });
            const item = document.createElement('li');
            item.append(anchor);
            return item;
        });
        const listing = document.createElement('ul');
        listing.append(...links);
        showNotice('No se guardó: hay datos para corregir', 'Lo que escribiste sigue en pantalla.', [listing]);
    }

    /** Lo que el navegador ya sabe que está mal: fechas imposibles, correos, enlaces, límites. */
    function browserErrors() {
        const errors = {};
        form.querySelectorAll('input:invalid, select:invalid, textarea:invalid').forEach(control => {
            const box = control.closest('.campo');
            const error = box && box.querySelector(':scope > .falla');
            if (error) errors[error.id.replace('error-', '')] = control.validationMessage;
        });
        return errors;
    }

    /** Vuelve a leer la página: trae permisos vigentes y la última modificación guardada. */
    async function freshConfig() {
        const response = await fetch(root.location.href, { credentials: 'same-origin', cache: 'no-store' });
        const element = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('panel-config');
        if (element) return JSON.parse(element.textContent);
        throw mapError(response.status === 200 ? 401 : response.status, null);
    }

    async function request(url, options) {
        const response = await fetch(url, { credentials: 'same-origin', ...options });
        let body = null;
        try { body = await response.json(); } catch (error) { /* Respuesta que no es JSON: la trata mapError. */ }
        return { ok: response.ok && body !== null, status: response.status, body };
    }

    function showFailure(failure) {
        if (failure.type === 'field' && byId(`error-${failure.field}`)) showErrors({ [failure.field]: failure.message });
        else if (failure.type === 'session') showSession();
        else showNotice('No se pudo completar', failure.type ? failure.message : 'No hay conexión con el sitio. Lo que escribiste sigue en pantalla.');
    }

    async function exclusive(message, action) {
        if (busy) return;
        busy = true;
        saveButton.disabled = true;
        const toggle = byId('alternar');
        if (toggle) toggle.disabled = true;
        state.textContent = message;
        try {
            await action();
        } catch (failure) {
            showFailure(failure);
        }
        if (toggle) toggle.disabled = false;
        busy = false;
        refreshState();
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy) return;
        clearErrors();
        const { values, errors } = validate(config.entidad, collect());
        const all = { ...browserErrors(), ...errors };
        if (Object.keys(all).length) { showErrors(all); return; }
        exclusive('Guardando…', async () => {
            const payload = config.id ? changedFields(initial, values) : newFields(values);
            const current = await freshConfig();
            // shortcut: queda un instante entre leer y guardar, pasar el control a la API si hay conflictos reales.
            if (current.modificado !== config.modificado) {
                showNotice('Otra persona guardó este registro mientras lo editabas', 'Tus cambios siguen en pantalla y no se guardaron. Abrí la versión actual en otra pestaña y compará. Para guardar los tuyos, recargá esta página y volvé a escribirlos.', [link('Abrir la versión actual', root.location.href, true)]);
                return;
            }
            const result = await request(config.id ? `${config.rest}/${config.id}` : config.rest, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': current.restNonce },
                body: JSON.stringify(payload),
            });
            if (!result.ok) throw mapError(result.status, result.body);
            root.removeEventListener('beforeunload', warnBeforeLeaving);
            sessionStorage.setItem(savedKey, '1');
            if (config.id) root.location.reload();
            else root.location.assign(`${config.panel}${result.body.id}/`);
            await new Promise(() => {}); // La página se está yendo: no reactivar el botón.
        });
    });

    /* Filas repetibles */
    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const row = button.closest('.grupo, .fila');
        const item = row && (button.closest('li'));
        if (button.dataset.agregar) {
            const name = button.dataset.agregar;
            const target = button.parentElement.querySelector(`:scope > [data-lista="${name}"]`);
            target.append(form.querySelector(`template[data-fila="${name}"]`).content.cloneNode(true));
            target.lastElementChild.querySelector('input').focus();
        } else if ('quitar' in button.dataset) {
            const add = item.parentElement.parentElement.querySelector(`:scope > [data-agregar="${item.parentElement.dataset.lista}"]`);
            item.remove();
            add.focus();
        } else if ('subir' in button.dataset && item.previousElementSibling) {
            item.previousElementSibling.before(item);
            button.focus();
        } else if ('bajar' in button.dataset && item.nextElementSibling) {
            item.nextElementSibling.after(item);
            button.focus();
        } else return;
        refreshState();
    });
    form.addEventListener('input', event => {
        if (event.target.id === 'fecha_inicio' && byId('anio_inicio') && event.target.value) byId('anio_inicio').value = event.target.value.slice(0, 4);
        refreshState();
    });

    /* Preinscripción */
    const registration = byId('preinscripcion');
    const toggle = byId('alternar');
    if (toggle) {
        const dialog = byId('dialogo');
        const paint = () => {
            const open = registration.hasAttribute('data-abierta');
            registration.classList.toggle('es-abierta', open);
            byId('preinscripcion-estado').textContent = open ? 'Preinscripción abierta' : 'Preinscripción cerrada';
            registration.querySelector('p').textContent = open ? 'El portal recibe preinscripciones.' : 'No recibe preinscripciones.';
            toggle.textContent = open ? 'Cerrar preinscripción' : 'Abrir preinscripción';
        };
        toggle.addEventListener('click', () => {
            const open = registration.hasAttribute('data-abierta');
            const siblings = registration.dataset.hermanas;
            byId('dialogo-titulo').textContent = `¿${open ? 'Cerrar' : 'Abrir'} la preinscripción de ${registration.dataset.nombre}?`;
            byId('dialogo-texto').textContent = (open ? 'El portal deja de recibir preinscripciones.' : 'El portal empieza a recibir preinscripciones.') + (siblings ? ` También se cierra: ${siblings}.` : '');
            byId('dialogo-si').textContent = open ? 'Cerrar preinscripción' : 'Abrir preinscripción';
            dialog.returnValue = '';
            dialog.showModal();
        });
        dialog.addEventListener('close', () => {
            if (dialog.returnValue !== 'si') return;
            clearErrors();
            const open = registration.hasAttribute('data-abierta');
            const kind = config.entidad === 'cohortes' ? 'cohorte' : 'edicion';
            exclusive(open ? 'Cerrando preinscripción…' : 'Abriendo preinscripción…', async () => {
                const current = await freshConfig();
                const result = await request(config.ajax, {
                    method: 'POST',
                    body: new URLSearchParams({ action: `flacso_${open ? 'cerrar' : 'abrir'}_preinscripcion_${kind}`, [`${kind}_id`]: config.id, _wpnonce: current.preinscripcionNonce }),
                });
                if (!result.ok || !result.body.success) throw { type: 'general', message: (result.body && result.body.data && result.body.data.message) || 'No se cambió la preinscripción. Probá de nuevo.' };
                registration.toggleAttribute('data-abierta', !open);
                registration.dataset.hermanas = '';
                paint();
            });
        });
    }

    function warnBeforeLeaving(event) { if (isDirty()) event.preventDefault(); }

    initial = collect();
    root.addEventListener('beforeunload', warnBeforeLeaving);
    // El editor de texto se crea después de esta línea y avisa sus cambios por su cuenta.
    root.addEventListener('load', () => {
        if (root.tinymce) {
            const watch = editor => editor.on('input change undo redo', refreshState);
            root.tinymce.editors.forEach(watch);
            root.tinymce.on('AddEditor', added => watch(added.editor));
        }
    });
    refreshState();
    if (sessionStorage.getItem(savedKey)) {
        sessionStorage.removeItem(savedKey);
        state.textContent = 'Cambios guardados';
        state.className = 'bien';
    }
}(typeof window === 'undefined' ? globalThis : window));
