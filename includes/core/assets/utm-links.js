(function () {
  'use strict';

  var cfg = window.flacsoUtmConfig || {};
  var FORM_HOST = cfg.formHost || 'preinscripciones.flacso.edu.uy';
  var KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'fbclid', 'gclid', 'gbraid', 'wbraid'];
  var STORE_KEY = 'flacso_utm';
  var TTL_MS = 30 * 24 * 60 * 60 * 1000; // La campaña que trajo a la persona vale 30 días.
  // Solo si el seguimiento de Meta está habilitado en el sitio (lo decide PHP).
  var WRITE_FBC = cfg.writeFbc === true;

  function readCookie(name) {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    try {
      return match ? decodeURIComponent(match[1]) : '';
    } catch (e) {
      return '';
    }
  }

  // _fbc = fb.<subdominio>.<momento del clic>.<fbclid>
  function fbclidFromFbc(fbc) {
    var match = /^fb\.\d+\.\d+\.(.+)$/.exec(fbc || '');
    return match ? match[1].slice(0, 200) : '';
  }

  // Si el píxel no llegó a escribir _fbc (bloqueadores, navegadores integrados), se guarda aquí 30 días en
  // .flacso.edu.uy: el portal de preinscripciones la lee de la cabecera Cookie y se la pasa a Meta.
  function writeFbc(fbclid) {
    if (!WRITE_FBC || !fbclid || readCookie('_fbc')) return;
    var parts = ['_fbc=' + encodeURIComponent('fb.1.' + Date.now() + '.' + fbclid), 'path=/', 'max-age=' + TTL_MS / 1000, 'SameSite=Lax'];
    if (window.location.protocol === 'https:') parts.push('Secure');
    if (/(^|\.)flacso\.edu\.uy$/.test(window.location.hostname)) parts.push('domain=.flacso.edu.uy');
    document.cookie = parts.join('; ');
  }

  // Sin cookies: localStorage sólo vive en este navegador y no viaja al servidor.
  function read() {
    try {
      var saved = JSON.parse(window.localStorage.getItem(STORE_KEY) || 'null');
      return saved && saved.exp > Date.now() ? saved.utm : {};
    } catch (e) {
      return {};
    }
  }

  function capture() {
    var params = new URLSearchParams(window.location.search);
    var found = {};
    KEYS.forEach(function (key) {
      var value = (params.get(key) || '').trim().slice(0, key === 'fbclid' ? 500 : 200); // los fbclid reales superan 200
      if (value) found[key] = value;
    });
    if (found.fbclid) writeFbc(found.fbclid);
    if (!Object.keys(found).length) return read();
    // utm_id/fbclid solos (clic orgánico de Meta) no deben borrar la campaña guardada.
    var campaign = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'].some(function (key) { return found[key]; });
    var next = campaign ? found : Object.assign({}, read(), found);
    try {
      window.localStorage.setItem(STORE_KEY, JSON.stringify({ utm: next, exp: Date.now() + TTL_MS }));
    } catch (e) { /* storage bloqueado: sólo esta página conserva el UTM */ }
    return next;
  }

  var utm = capture();
  // Sin fbclid guardado (storage vacío o bloqueado) se recupera de la cookie _fbc, que vive 30 días.
  var cookieFbclid = fbclidFromFbc(readCookie('_fbc'));
  if (cookieFbclid && !utm.fbclid) utm = Object.assign({}, utm, { fbclid: cookieFbclid });
  if (!Object.keys(utm).length) return;

  function decorate(link) {
    if (!link || !link.href || link.hostname !== FORM_HOST) return;
    var url = new URL(link.href);
    Object.keys(utm).forEach(function (key) {
      if (!url.searchParams.has(key)) url.searchParams.set(key, utm[key]); // un UTM puesto a mano en el link gana
    });
    link.href = url.toString();
  }

  document.querySelectorAll('a[href]').forEach(decorate);

  // Cubre links creados después de cargar la página: se completan justo antes de usarlos.
  ['pointerdown', 'click', 'focusin'].forEach(function (type) {
    document.addEventListener(type, function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      decorate(link);
    }, true);
  });
})();
