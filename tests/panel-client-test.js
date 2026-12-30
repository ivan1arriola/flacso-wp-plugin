'use strict';
const assert = require('node:assert/strict');
const { changedFields, newFields, payloadFor, saveInOrder, validate, mapError } = require('../modules/panel/assets/panel.js');

// Solo se envía lo que cambió; vaciar también es cambiar.
assert.deepEqual(changedFields({ a: '1', b: 'x', c: [1, 2] }, { a: '1', b: '', c: [2, 1] }), { b: '', c: [2, 1] });
assert.deepEqual(changedFields({ a: [{ id: 1 }] }, { a: [{ id: 1 }] }), {});
assert.deepEqual(newFields({ a: '', b: [], c: false, d: '0', e: 'x' }), { c: false, d: '0', e: 'x', preinscripcion_habilitada: false });

const errors = (entity, values) => Object.keys(validate(entity, values).errors);
assert.deepEqual(errors('cohortes', { numero: '1' }), []);
for (const numero of ['', '0', '-1']) assert.deepEqual(errors('cohortes', { numero }), ['numero']);
assert.equal(validate('cohortes', { numero: '1', fecha_inicio: '2027-03-15', anio_inicio: '' }).values.anio_inicio, '2027');
assert.equal(validate('cohortes', { numero: '1', fecha_inicio: '2027-03-15', anio_inicio: '2028' }).values.anio_inicio, '2028');
assert.deepEqual(errors('cohortes', { numero: '1', equipos: [{ nombre: 'A', docentes: [] }] }), ['equipos']);
assert.deepEqual(errors('cohortes', { numero: '1', equipos: [{ nombre: 'A', docentes: [{ id: 0 }] }] }), ['equipos']);
assert.deepEqual(errors('cohortes', { numero: '1', equipos: [{ nombre: 'A', docentes: [{ id: 5 }] }] }), []);

const edition = { fecha_inicio: '2027-02-10' };
assert.deepEqual(errors('ediciones', edition), []);
assert.deepEqual(errors('ediciones', { fecha_inicio: '' }), ['fecha_inicio']);
assert.deepEqual(errors('ediciones', { ...edition, fecha_fin: '2027-02-09' }), ['fecha_fin']);
assert.deepEqual(errors('ediciones', { ...edition, fecha_fin: '2027-02-10' }), []);
assert.deepEqual(errors('ediciones', { ...edition, docentes: [5, 0] }), ['docentes']);
assert.deepEqual(errors('ediciones', { ...edition, docentes: [5], coordinacion_academica: [6] }), ['docentes']);
assert.deepEqual(errors('ediciones', { ...edition, encuentros_sincronicos: [{ fecha: '', titulo: 'x' }] }), ['encuentros_sincronicos']);

// Cada error de la API llega al campo que corresponde.
const api = { invalid_cohort_number: 'numero', duplicate_cohort_number: 'numero', required_start_date: 'fecha_inicio', duplicate_edition: 'fecha_inicio', invalid_date_range: 'fecha_fin', invalid_price_table: 'tabla_precio_id' };
for (const [code, field] of Object.entries(api)) assert.deepEqual(mapError(400, { code, message: 'm' }), { type: 'field', field, message: 'm' });
assert.equal(mapError(400, { code: 'invalid_field', message: 'm', data: { field: 'modalidad' } }).field, 'modalidad');
assert.equal(mapError(401, null).type, 'session');
assert.equal(mapError(403, { code: 'rest_cookie_invalid_nonce' }).type, 'session');
assert.match(mapError(403, { code: 'rest_forbidden' }).message, /permiso/);
assert.match(mapError(404, null).message, /ya no existe/);
assert.equal(mapError(400, { code: 'otro', message: 'Detalle' }).message, 'Detalle');
assert.match(mapError(500, null).message, /no respondió/);

// Seminario.
assert.deepEqual(errors('seminarios', { nombre: ' ' }), ['nombre']);
assert.deepEqual(errors('seminarios', { nombre: 'A', programa_academico_id: '0' }), ['programa_academico_id']);
assert.deepEqual(errors('seminarios', { nombre: 'A', programa_academico_id: '7' }), []);
assert.equal(mapError(400, { code: 'invalid_parent', message: 'm' }, 'seminarios').field, 'programa_academico_id');
assert.equal(mapError(400, { code: 'invalid_parent', message: 'm' }, 'ediciones').field, 'seminario_id');
assert.equal(mapError(400, { code: 'required_name', message: 'm' }, 'seminarios').field, 'nombre');
assert.equal(mapError(400, { code: 'invalid_seminar_email', message: 'm' }, 'seminarios').field, 'correo_seminario');

// Qué se envía de cada bloque: los textos del formato anterior acompañan al primer guardado.
const before = { a: '1', viejo: 'texto', otro: 'x' };
assert.deepEqual(payloadFor({ id: 4, initial: before, heredados: ['viejo'] }, { ...before, a: '2' }), { viejo: 'texto', a: '2' });
assert.deepEqual(payloadFor({ id: 4, initial: before, heredados: ['viejo'] }, { ...before, viejo: '' }), { viejo: '' });
assert.deepEqual(payloadFor({ id: 4, initial: before, heredados: [] }, { ...before, a: '2' }), { a: '2' });
assert.deepEqual(payloadFor({ id: 0, initial: {}, heredados: [] }, { a: '2', b: '' }), { a: '2', preinscripcion_habilitada: false });

(async () => {
    const order = [];
    const send = fail => async item => { order.push(item); if (item === fail) throw new Error(item); return `ok ${item}`; };
    assert.deepEqual(await saveInOrder(['seminario', 'edicion'], send()), { saved: [['seminario', 'ok seminario'], ['edicion', 'ok edicion']] });
    const second = await saveInOrder(['seminario', 'edicion'], send('edicion'));
    assert.deepEqual([second.saved.length, second.failed, second.failure.message], [1, 'edicion', 'edicion']);
    order.length = 0;
    const first = await saveInOrder(['seminario', 'edicion'], send('seminario'));
    assert.deepEqual([first.saved, order], [[], ['seminario']], 'si falla el primero no envía el segundo');
    console.log('OK panel client: cambios, validación, errores y orden de guardado');
})().catch(error => { console.error(error); process.exit(1); });
