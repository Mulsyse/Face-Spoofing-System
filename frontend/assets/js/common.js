/* Utilitas bersama: pemanggilan API (CSRF), pembuat elemen aman, toast. */
(() => {
  'use strict';
  const base = document.body.dataset.base || '';
  const csrf = () => (document.querySelector('meta[name="csrf"]') || {}).content || '';

  async function api(path, body, method = 'POST') {
    const opt = { method, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf() } };
    if (method !== 'GET') {
      opt.headers['Content-Type'] = 'application/json';
      opt.body = JSON.stringify(body || {});
    }
    let res;
    try {
      res = await fetch(base + '/' + path, opt);
    } catch (_) {
      return { status: 0, data: { ok: false, message: 'Tidak dapat menghubungi server. Pastikan Apache berjalan.' } };
    }
    let data;
    try { data = await res.json(); } catch (_) { data = { ok: false, message: 'Respons server tidak valid.' }; }
    return { status: res.status, data };
  }

  /** Buat elemen dengan textContent (bukan innerHTML) agar bebas XSS. */
  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = String(text);
    return n;
  }

  function toast(message, kind = 'info', ms = 5000) {
    let wrap = document.querySelector('.toast-wrap');
    if (!wrap) { wrap = el('div', 'toast-wrap'); wrap.setAttribute('role', 'status'); wrap.setAttribute('aria-live', 'polite'); document.body.appendChild(wrap); }
    const cls = { ok: 'alert-success', bad: 'alert-danger', warn: 'alert-warning', info: 'alert-primary' }[kind] || 'alert-primary';
    const t = el('div', 'alert shadow-sm mb-0 ' + cls, message);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), ms);
  }

  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  window.FRAS = Object.assign(window.FRAS || {}, { api, el, toast, sleep, base });
})();
