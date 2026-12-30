/* Panel propio: búsqueda en listados y guardado de seminarios, cohortes y ediciones. */
(function (root) {
    'use strict';

    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const isEmpty = value => value === '' || (Array.isArray(value) && !value.length);

    /** Solo lo que cambió. Un campo vaciado también cambió: se envía vacío. */
    function changedFields(before, after) {
        return Object.fromEntries(Object.entries(after).filter(([key, value]) => !same(before[key], value)));
    }

    /** Un alta no envía los campos vacíos y nace cerrada: sin ese dato, una edición queda abierta por fecha. */
    function newFields(values) {
        return { ...Object.fromEntries(Object.entries(values).filter(([, value]) => !isEmpty(value))), preinscripcion_habilitada: false };
    }

    /** Qué enviar de un bloque con cambios. Los textos del formato anterior acompañan al primer guardado: si no, seguirían sin verse. */
    function payloadFor(block, values) {
        if (!block.id) return newFields(values);
        return { ...Object.fromEntries(block.heredados.map(name => [name, values[name]])), ...changedFields(block.initial, values) };
    }

    /** De a uno y en orden; se detiene en el primero que falla y dice cuáles quedaron guardados. */
    async function saveInOrder(items, send) {
        const saved = [];
        for (const item of items) {
            try {
                saved.push([item, await send(item)]);
            } catch (failure) {
                return { saved, failed: item, failure };
            }
        }
        return { saved };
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
        } else if (entity === 'seminarios') {
            if (!values.nombre.trim()) errors.nombre = 'Escribí el nombre del seminario.';
            if (values.programa_academico_id === '0') errors.programa_academico_id = 'Elegí un programa académico.';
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
        required_name: 'nombre', invalid_seminar_email: 'correo_seminario',
    };
    const PARENT_FIELD = { seminarios: 'programa_academico_id', ediciones: 'seminario_id', cohortes: 'oferta_academica_id' };

    /** @returns {{type: 'field'|'session'|'general', field?: string, message: string}} */
    function mapError(status, body, entity) {
        const code = (body && body.code) || '';
        const field = (body && body.data && body.data.field) || (code === 'invalid_parent' ? PARENT_FIELD[entity] : FIELD_BY_CODE[code]);
        if (field) return { type: 'field', field, message: code === 'invalid_field' ? 'Este valor no es válido. Revisalo y volvé a guardar.' : body.message };
        if (status === 401 || code === 'rest_cookie_invalid_nonce') return { type: 'session', message: '' };
        if (status === 403) return { type: 'general', message: 'Tu usuario no tiene permiso para guardar este registro.' };
        if (status === 404) return { type: 'general', message: 'Este registro ya no existe. Puede que otra persona lo haya borrado.' };
        return { type: 'general', message: (body && body.message) || 'El sitio no respondió como se esperaba. Probá de nuevo en unos minutos.' };
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { changedFields, newFields, payloadFor, saveInOrder, validate, mapError };
        return;
    }

    const byId = id => document.getElementById(id);
    const savedKey = 'flacso-panel-guardado';
    if (!byId('formulario') && sessionStorage.getItem(savedKey)) {
        const message = document.createElement('p');
        message.className = 'nota';
        message.setAttribute('role', 'status');
        message.textContent = sessionStorage.getItem(savedKey);
        sessionStorage.removeItem(savedKey);
        byId('contenido').prepend(message);
    }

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
    let busy = false;
    /** Seminario y edición comparten página: cada bloque tiene sus campos, su registro y lo último que se guardó. */
    const blocks = config.bloques.map(block => ({ ...block, box: form.querySelector(`[data-entidad="${block.entidad}"]`) }));
    const idOf = (block, field) => `${block.entidad}_${field}`;
    // La dirección pasa a nombrar la edición: si otra persona crea una más nueva, esta página sigue mostrando la misma.
    if (config.direccion) root.history.replaceState(null, '', config.direccion);

    const rowsOf = (name, scope) => [...scope.querySelector(`[data-lista="${name}"]`).children];
    const get = (row, key) => { const control = row.querySelector(`[data-k="${key}"]`); return control.type === 'checkbox' ? control.checked : control.value.trim(); };
    /** 0 si hay texto que no corresponde a nadie; null si está vacío. */
    const personId = row => { const label = get(row, 'persona'); return label === '' ? null : personIds.get(label) || 0; };

    const readers = {
        docentes: box => {
            const people = rowsOf('docentes', box).map(row => ({ id: personId(row), coordinates: get(row, 'coordina') })).filter(person => person.id !== null);
            return {
                docentes: [...new Set(people.map(person => person.id))],
                coordinacion_academica: [...new Set(people.filter(person => person.coordinates && person.id).map(person => person.id))],
            };
        },
        objetivos_especificos: box => ({ objetivos_especificos: rowsOf('objetivos_especificos', box).map(row => get(row, 'texto')).filter(Boolean) }),
        composicion_academica: box => ({
            composicion_academica: rowsOf('composicion_academica', box).map(row => ({ titulo: get(row, 'titulo'), contenido: get(row, 'contenido') })).filter(part => part.titulo || part.contenido),
        }),
        encuentros_sincronicos: box => ({
            encuentros_sincronicos: rowsOf('encuentros_sincronicos', box).map(row => {
                const meeting = Object.fromEntries(['fecha', 'hora_inicio', 'hora_fin', 'zona_horaria', 'titulo'].map(key => [key, get(row, key)]));
                if (!meeting.titulo) delete meeting.titulo;
                return meeting;
            }).filter(meeting => meeting.fecha || meeting.hora_inicio || meeting.hora_fin || meeting.titulo),
        }),
        equipos: box => ({
            equipos: rowsOf('equipos', box).map(group => ({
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

    function collect(block) {
        const values = {};
        block.box.querySelectorAll('[data-field]').forEach(control => {
            values[control.dataset.field] = control.type === 'checkbox' ? control.checked : control.value;
        });
        block.box.querySelectorAll('[data-editor]').forEach(box => {
            const name = box.dataset.editor;
            const editor = root.tinymce && root.tinymce.get(idOf(block, name));
            // TinyMCE reescribe el HTML al cargarlo: sin cambios de la persona, vale el texto original.
            if (editor && !editor.isHidden() && editor.isDirty()) {
                editor.save();
                editor.setDirty(true);
            }
            values[name] = byId(idOf(block, name)).value;
        });
        Object.keys(readers).forEach(name => { if (block.box.querySelector(`[data-lista="${name}"]`)) Object.assign(values, readers[name](block.box)); });
        return values;
    }

    const dirtyBlocks = () => blocks.filter(block => !same(block.initial, collect(block)));
    function refreshState() {
        if (busy) return;
        const dirty = dirtyBlocks();
        const where = blocks.length > 1 ? ` en ${dirty.map(block => block.titulo).join(' y ')}` : '';
        state.textContent = dirty.length ? `Cambios sin guardar${where}` : 'Sin cambios';
        state.className = '';
        saveButton.disabled = !dirty.length;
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

    /** `id` identifica al campo en la página: entidad y nombre. */
    const controlOf = id => (root.tinymce && root.tinymce.get(id) ? null : byId(id));

    function clearErrors() {
        notice.hidden = true;
        form.querySelectorAll('.falla').forEach(error => { error.hidden = true; error.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach(control => control.removeAttribute('aria-invalid'));
    }

    function showErrors(errors, title = 'No se guardó: hay datos para corregir') {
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
        showNotice(title, 'Lo que escribiste sigue en pantalla.', [listing]);
    }

    /** Lo que el navegador ya sabe que está mal: fechas imposibles, correos, enlaces, límites. */
    function browserErrors(block) {
        const errors = {};
        block.box.querySelectorAll('input:invalid, select:invalid, textarea:invalid').forEach(control => {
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

    function showFailure(failure, block, title) {
        const id = block && failure.type === 'field' ? idOf(block, failure.field) : '';
        if (id && byId(`error-${id}`)) showErrors({ [id]: failure.message }, title);
        else if (failure.type === 'session' && !title) showSession();
        else showNotice(title || 'No se pudo completar', failure.type === 'session' ? 'Tu sesión venció. Iniciá sesión en otra pestaña y volvé a guardar desde esta: lo que escribiste sigue acá.' : failure.type ? failure.message : 'No hay conexión con el sitio. Lo que escribiste sigue en pantalla.');
    }

    async function exclusive(message, action) {
        if (busy) return;
        busy = true;
        saveButton.disabled = true;
        const toggle = byId('alternar');
        const actions = [toggle, ...form.querySelectorAll('[data-papelera]')].filter(Boolean);
        actions.forEach(button => { button.disabled = true; });
        state.textContent = message;
        try {
            await action();
        } catch (failure) {
            showFailure(failure);
        }
        actions.forEach(button => { button.disabled = false; });
        busy = false;
        refreshState();
    }

    /** Muestra lo guardado. No termina: la página se está yendo y el botón no debe reactivarse. */
    function reload(message, url) {
        root.removeEventListener('beforeunload', warnBeforeLeaving);
        sessionStorage.setItem(savedKey, message);
        if (url) root.location.assign(url);
        else root.location.reload();
        return new Promise(() => {});
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy) return;
        clearErrors();
        const pending = dirtyBlocks().map(block => {
            const entered = collect(block);
            return { block, entered, ...validate(block.entidad, entered) };
        });
        const all = {};
        pending.forEach(({ block, errors }) => {
            const own = Object.fromEntries(Object.entries(errors).map(([field, message]) => [idOf(block, field), message]));
            Object.assign(all, browserErrors(block), own);
        });
        if (Object.keys(all).length) { showErrors(all); return; }
        if (!pending.length) return;
        exclusive('Guardando…', async () => {
            const current = await freshConfig();
            // shortcut: queda un instante entre leer y guardar, pasar el control a la API si hay conflictos reales.
            const stale = pending.find(({ block }) => {
                const now = current.bloques.find(item => item.entidad === block.entidad);
                return block.id && (!now || now.modificado !== block.modificado);
            });
            if (stale) {
                showNotice(`Otra persona guardó ${blocks.length > 1 ? `«${stale.block.titulo}»` : 'este registro'} mientras lo editabas`, 'Tus cambios siguen en pantalla y no se guardaron. Abrí la versión actual en otra pestaña y compará. Para guardar los tuyos, recargá esta página y volvé a escribirlos.', [link('Abrir la versión actual', root.location.href, true)]);
                return;
            }
            const { saved, failed, failure } = await saveInOrder(pending, async ({ block, values }) => {
                const result = await request(block.id ? `${block.rest}/${block.id}` : block.rest, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': current.restNonce },
                    body: JSON.stringify(payloadFor(block, values)),
                });
                if (!result.ok) throw mapError(result.status, result.body, block.entidad);
                return result.body;
            });
            if (failed) {
                // Lo que sí se guardó no se vuelve a enviar.
                saved.forEach(([{ block, entered }, body]) => Object.assign(block, { initial: entered, modificado: body.modificado, heredados: [] }));
                showFailure(failure, failed.block, saved.length ? `Se guardó «${saved.map(([{ block }]) => block.titulo).join(', ')}», pero no «${failed.block.titulo}»` : undefined);
                return;
            }
            const last = blocks[blocks.length - 1];
            const done = saved.find(([{ block }]) => block === last);
            // Un alta, o una edición que pasó a otro seminario, tiene otra dirección.
            const moved = done && (!last.id || (last.entidad === 'ediciones' && done[0].entered.seminario_id !== last.initial.seminario_id));
            await reload('Cambios guardados', moved ? `${config.panel}${last.entidad}/${done[1].id}/` : '');
        });
    });

    /* Color y programa heredados del posgrado */
    form.addEventListener('change', event => {
        const block = event.target.closest('[data-entidad="seminarios"]');
        if (event.target.dataset.field !== 'oferta_academica_id' || !block) return;
        const option = event.target.selectedOptions[0];
        const inherits = block.querySelector('[data-herencia]');
        block.style.setProperty('--oferta', option.dataset.color || 'var(--azul)');
        inherits.hidden = option.value === '0';
        inherits.querySelector('b').textContent = option.textContent;
        block.querySelector('[data-libre]').hidden = option.value !== '0';
        const program = block.querySelector('[data-field="programa_academico_id"]');
        const inherited = Number(option.dataset.programa) > 0;
        if (inherited) program.value = option.dataset.programa;
        program.disabled = inherited;
        block.querySelector('[data-programa-heredado]').hidden = !inherited;
        refreshState();
    });

    /* Imagen destacada */
    let library;
    function setImage(id, url) {
        const box = form.querySelector('[data-imagen]');
        box.querySelector('input').value = id;
        const preview = document.createElement('img');
        preview.src = url;
        preview.alt = '';
        box.querySelector('.imagen__vista').replaceChildren(...(url ? [preview] : []));
        box.querySelector('[data-quitar-imagen]').hidden = !id;
        refreshState();
    }
    function chooseImage() {
        if (!root.wp || !root.wp.media) {
            showNotice('No se pudo abrir la biblioteca de medios', 'Guardá tus cambios, recargá la página y probá de nuevo.');
            return;
        }
        if (!library) {
            library = root.wp.media({ title: 'Imagen destacada', library: { type: 'image' }, multiple: false, button: { text: 'Usar esta imagen' } });
            library.on('select', () => {
                const image = library.state().get('selection').first().toJSON();
                setImage(String(image.id), ((image.sizes && image.sizes.medium) || image).url);
            });
        }
        library.open();
    }

    /* Calendario: la API guarda la dirección del PDF. */
    let documents;
    function choosePdf(control) {
        if (!root.wp || !root.wp.media) {
            showNotice('No se pudo abrir la biblioteca de medios', 'Guardá tus cambios, recargá la página y probá de nuevo.');
            return;
        }
        if (!documents) {
            documents = root.wp.media({ title: 'Calendario académico', library: { type: 'application/pdf' }, multiple: false, button: { text: 'Usar este PDF' } });
            documents.on('select', () => {
                control.value = documents.state().get('selection').first().toJSON().url;
                refreshState();
            });
        }
        documents.open();
    }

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
            target.lastElementChild.querySelector('input, textarea').focus();
        } else if ('elegirImagen' in button.dataset) {
            chooseImage();
        } else if (button.dataset.elegirPdf) {
            choosePdf(byId(button.dataset.elegirPdf));
        } else if (button.dataset.papelera) {
            moveToTrash(blocks.find(block => block.entidad === button.dataset.papelera));
            return;
        } else if ('quitarImagen' in button.dataset) {
            setImage('0', '');
            form.querySelector('[data-elegir-imagen]').focus();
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
        const year = byId('cohortes_anio_inicio');
        if (event.target.id === 'cohortes_fecha_inicio' && year && event.target.value) year.value = event.target.value.slice(0, 4);
        refreshState();
    });

    /* Confirmaciones */
    const dialog = byId('dialogo');
    let confirmed = null;
    function confirmAction(title, text, label, action) {
        byId('dialogo-titulo').textContent = title;
        byId('dialogo-texto').textContent = text;
        byId('dialogo-si').textContent = label;
        confirmed = action;
        dialog.returnValue = '';
        dialog.showModal();
    }
    dialog.addEventListener('close', () => { if (dialog.returnValue === 'si') confirmed(); });

    /* Papelera */
    const TRASH = {
        seminarios: ['el seminario', 'Seminario enviado a la papelera', () => 'seminarios/'],
        ediciones: ['la edición', 'Edición enviada a la papelera', entered => `seminarios/${entered.seminario_id}/`],
        cohortes: ['la cohorte', 'Cohorte enviada a la papelera', entered => (entered.oferta_academica_id === '0' ? 'ofertas/' : `ofertas/${entered.oferta_academica_id}/`)],
    };
    function moveToTrash(block) {
        const [name, done, next] = TRASH[block.entidad];
        if (dirtyBlocks().length) {
            showNotice('Tenés cambios sin guardar', `Guardalos, o recargá la página para descartarlos, antes de mandar ${name} a la papelera.`);
            return;
        }
        confirmAction(`¿Mandar ${name} a la papelera?`, 'Deja de verse en el sitio y de recibir preinscripciones. Se puede restaurar desde la papelera durante 30 días.', 'Mandar a la papelera', () => {
            clearErrors();
            exclusive('Enviando a la papelera…', async () => {
                const current = await freshConfig();
                const result = await request(`${block.rest}/${block.id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': current.restNonce } });
                if (!result.ok) throw mapError(result.status, result.body, block.entidad);
                await reload(done, config.panel + next(block.initial));
            });
        });
    }

    /* Preinscripción */
    const registration = byId('preinscripcion');
    const toggle = byId('alternar');
    if (toggle) {
        toggle.addEventListener('click', () => {
            if (dirtyBlocks().length) {
                showNotice('Primero guardá los cambios', 'La preinscripción se abre o se cierra con los datos guardados.');
                return;
            }
            const open = registration.hasAttribute('data-abierta');
            const siblings = registration.dataset.hermanas;
            confirmAction(`¿${open ? 'Cerrar' : 'Abrir'} la preinscripción de ${registration.dataset.nombre}?`, (open ? 'El portal deja de recibir preinscripciones.' : 'El portal empieza a recibir preinscripciones.') + (siblings ? ` También se cierra: ${siblings}.` : ''), open ? 'Cerrar preinscripción' : 'Abrir preinscripción', switchRegistration);
        });
        const switchRegistration = () => {
            clearErrors();
            const open = registration.hasAttribute('data-abierta');
            const block = blocks[blocks.length - 1];
            const kind = block.entidad === 'cohortes' ? 'cohorte' : 'edicion';
            exclusive(open ? 'Cerrando preinscripción…' : 'Abriendo preinscripción…', async () => {
                const current = await freshConfig();
                const result = await request(config.ajax, {
                    method: 'POST',
                    body: new URLSearchParams({ action: `flacso_${open ? 'cerrar' : 'abrir'}_preinscripcion_${kind}`, [`${kind}_id`]: block.id, _wpnonce: current.preinscripcionNonce }),
                });
                if (!result.ok || !result.body.success) throw { type: 'general', message: (result.body && result.body.data && result.body.data.message) || 'No se cambió la preinscripción. Probá de nuevo.' };
                await reload(open ? 'Preinscripción cerrada' : 'Preinscripción abierta');
            });
        };
    }

    function warnBeforeLeaving(event) { if (dirtyBlocks().length) event.preventDefault(); }

    blocks.forEach(block => { block.initial = collect(block); });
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
    const saved = sessionStorage.getItem(savedKey);
    if (saved) {
        sessionStorage.removeItem(savedKey);
        state.textContent = saved;
        state.className = 'bien';
    }
}(typeof window === 'undefined' ? globalThis : window));
