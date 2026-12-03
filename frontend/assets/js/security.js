/* Halaman Security Testing: jalankan skenario, tampilkan verdict otomatis & statistik. */
(() => {
  'use strict';
  const { api, el, toast, Camera, ScanUI, scan, renderResult } = window.FRAS;

  const form = document.getElementById('test-form');
  const camRoot = document.getElementById('cam');
  const video = document.getElementById('video');
  const btnCam = document.getElementById('btn-cam');
  const btnRun = document.getElementById('btn-run');
  const resultBox = document.getElementById('result');
  const verdictBox = document.getElementById('verdict');
  const statsRoot = document.getElementById('stats');
  const recentBody = document.getElementById('recent-body');
  const scenarios = JSON.parse(document.getElementById('scenario-data').textContent);
  const cam = new Camera(video);
  const ui = new ScanUI(camRoot);
  let busy = false;

  const version = () => Number(form.elements.version.value) === 2 ? 2 : 1;
  const scenario = () => form.elements.scenario.value;
  const fmt = (v, suffix = '%') => (v === null || v === undefined ? '–' : v + suffix);

  /* ---------------------------------------------------------- statistik */
  function metric(n, l) {
    const d = el('div', 'metric');
    d.append(el('div', 'n', n), el('div', 'l', l));
    return d;
  }

  function statCard(title, pill, s) {
    const col = el('div', 'col-lg-6');
    const card = el('div', 'card h-100');
    const head = el('div', 'card-header d-flex justify-content-between align-items-center');
    head.append(el('span', '', title), el('span', 'pill ' + pill, s.total + ' pengujian'));
    const body = el('div', 'card-body');

    const g1 = el('div', 'row row-cols-4 g-0 mb-2');
    [[s.total, 'Total pengujian'], [s.accepted, 'Autentikasi berhasil'], [s.rejected, 'Autentikasi gagal'], [s.spoof_detected, 'Spoofing terdeteksi']]
      .forEach(([n, l]) => { const c = el('div', 'col'); c.appendChild(metric(n, l)); g1.appendChild(c); });
    body.appendChild(g1);

    const rc = s.recognition, pad = s.pad;
    const sec = (label, rows, note) => {
      body.appendChild(el('hr', 'my-2'));
      body.appendChild(el('div', 'stat-label mb-1', label));
      const dl = el('dl', 'kv mb-1');
      rows.forEach(([k, v]) => { dl.append(el('dt', '', k), el('dd', '', v)); });
      body.appendChild(dl);
      body.appendChild(el('div', 'note', note));
    };
    sec('Face Recognition Accuracy (pemilik vs orang lain)', [
      ['Akurasi', fmt(rc.accuracy) + '  (n=' + rc.samples + ')'],
      ['TAR – pengguna asli diterima', fmt(rc.tar)],
      ['FRR – pengguna asli ditolak', fmt(rc.frr)],
      ['FAR – orang lain diterima', fmt(rc.far)],
    ], 'Mengukur kemampuan mengenali identitas. Tidak menunjukkan ketahanan terhadap spoofing.');
    sec('Presentation Attack Detection (PAD)', [
      ['Serangan diuji', pad.attacks],
      ['APCER – serangan LOLOS', fmt(pad.apcer) + (pad.attacks ? '  (' + pad.attacks_accepted + '/' + pad.attacks + ')' : '')],
      ['Deteksi spoofing berhasil', fmt(pad.detection_rate)],
      ['Serangan ditolak (apa pun alasannya)', fmt(pad.rejection_rate)],
      ['BPCER – asli ditolak oleh liveness', fmt(pad.bpcer)],
    ], 'Mengukur ketahanan terhadap foto/layar/video. Sampel kecil → hanya indikatif, bukan bukti keamanan.');
    card.append(head, body);
    col.appendChild(card);
    return col;
  }

  function scenarioTable(stats) {
    const wrap = el('div', 'col-12');
    const card = el('div', 'card');
    card.appendChild(el('div', 'card-header', 'Hasil per skenario (diterima / total)'));
    const tw = el('div', 'table-responsive');
    const t = el('table', 'table table-sm table-fixed mb-0 align-middle');
    const thead = el('thead'); const hr = el('tr');
    ['Skenario', 'Harapan V1', 'Hasil V1', 'Harapan V2', 'Hasil V2'].forEach((h) => hr.appendChild(el('th', '', h)));
    thead.appendChild(hr); t.appendChild(thead);
    const tb = el('tbody');
    Object.entries(scenarios).forEach(([key, sc]) => {
      const tr = el('tr');
      tr.appendChild(el('td', 'fw-semibold', sc.label));
      [['v1', 'Version 1'], ['v2', 'Version 2']].forEach(([k, ver]) => {
        tr.appendChild(el('td', 'text-muted-2', sc[k]));
        const r = (stats[ver].scenarios || {})[key];
        const td = el('td');
        if (!r) td.textContent = '–';
        else {
          td.appendChild(el('span', 'fw-semibold', r.accepted + ' / ' + r.n));
          if (r.detected) td.appendChild(el('span', 'pill pill-green ms-2', r.detected + ' terdeteksi'));
        }
        tr.appendChild(td);
      });
      tb.appendChild(tr);
    });
    t.appendChild(tb); tw.appendChild(t); card.appendChild(tw); wrap.appendChild(card);
    return wrap;
  }

  function renderStats(stats) {
    statsRoot.replaceChildren(
      statCard('Version 1 – Vulnerable', 'pill-red', stats['Version 1']),
      statCard('Version 2 – Improved', 'pill-blue', stats['Version 2']),
      scenarioTable(stats),
    );
  }

  function renderRecent(rows) {
    recentBody.replaceChildren();
    if (!rows.length) {
      const tr = el('tr'); const td = el('td', 'text-muted-2 text-center py-3', 'Belum ada pengujian.'); td.colSpan = 5; tr.appendChild(td); recentBody.appendChild(tr); return;
    }
    rows.forEach((r) => {
      const tr = el('tr');
      tr.appendChild(el('td', 'text-nowrap', r.created_at));
      tr.appendChild(el('td', '', r.version));
      tr.appendChild(el('td', '', (scenarios[r.scenario] || {}).label || r.scenario));
      tr.appendChild(el('td', '', r.face_distance === null ? '–' : Number(r.face_distance).toFixed(4)));
      const tdv = el('td'); tdv.appendChild(el('span', 'pill ' + (r.verdict.startsWith('SERANGAN BERHASIL') || r.verdict.includes('false') ? 'pill-red' : r.spoofing_detected == 1 ? 'pill-green' : 'pill-gray'), r.verdict));
      tr.appendChild(tdv);
      recentBody.appendChild(tr);
    });
  }

  async function refresh() {
    const { data } = await api('backend/php/api/security_stats.php', null, 'GET');
    if (data.ok) { renderStats(data.stats); renderRecent(data.recent || []); }
  }

  /* ----------------------------------------------------------- pengujian */
  function updateExpected() {
    const sc = scenarios[scenario()];
    document.getElementById('expected').textContent = sc ? (version() === 2 ? sc.v2 : sc.v1) : '';
    document.getElementById('how').textContent = sc ? sc.how : '';
  }
  form.querySelectorAll('input[name="version"], input[name="scenario"]').forEach((i) => i.addEventListener('change', updateExpected));
  updateExpected();

  btnCam.addEventListener('click', async () => {
    if (cam.active) return;
    btnCam.disabled = true;
    try {
      await cam.start();
      ui.hidePlaceholder(true); ui.state(null, 'Kamera aktif'); ui.instruction('Siapkan media uji di depan kamera');
      btnRun.disabled = false;
    } catch (e) { toast(e.message, 'bad'); btnCam.disabled = false; }
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (busy || !cam.active) { if (!cam.active) toast('Aktifkan kamera terlebih dahulu.', 'warn'); return; }
    busy = true; btnRun.disabled = true; resultBox.hidden = true; verdictBox.hidden = true;
    form.querySelectorAll('input').forEach((i) => { i.disabled = true; });
    const v = version(), sc = scenario();
    try {
      const payload = await scan(v, cam, ui);
      ui.state('scanning', 'Menganalisis');
      const { status, data } = await api('backend/php/api/security_test.php', Object.assign({ version: v, scenario: sc }, payload));
      if (!data.ok) { ui.state('bad', 'Galat'); toast(data.message || ('Pengujian gagal (' + status + ').'), 'bad', 8000); }
      else {
        renderResult(resultBox, data.result, v, true);
        ui.state(data.result.authenticated ? 'ok' : 'bad', data.result.authenticated ? 'Diterima' : 'Ditolak');
        verdictBox.hidden = false;
        if (data.stored) {
          const bad = data.verdict.startsWith('SERANGAN BERHASIL') || data.verdict.includes('false');
          verdictBox.className = 'alert mb-3 ' + (bad ? 'alert-danger' : 'alert-success');
          verdictBox.textContent = 'Verdict otomatis: ' + data.verdict + ' — Harapan: ' + data.expected + '.';
          renderStats(data.stats); await refresh();
        } else {
          verdictBox.className = 'alert alert-warning mb-3';
          verdictBox.textContent = 'Pengujian tidak dihitung (kegagalan teknis: ' + (data.result.message || 'wajah tidak terbaca') + '). Ulangi.';
        }
      }
    } catch (e) { ui.state('bad', 'Galat'); toast(e.message || 'Terjadi kesalahan.', 'bad'); }
    busy = false; btnRun.disabled = false; ui.progress(0);
    form.querySelectorAll('input').forEach((i) => { i.disabled = false; });
  });

  window.addEventListener('beforeunload', () => cam.stop());
  refresh();
})();
