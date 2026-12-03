/* Alur pemindaian wajah (dipakai Login dan Security Testing) + penampil hasil.
 *
 * Version 1 : satu frame setelah hitung mundur.
 * Version 2 : minta challenge acak dari server -> rekam frame per langkah
 *             (fase netral, lalu tiap aksi) -> kirim semua frame.
 */
(() => {
  'use strict';
  const { api, el, sleep } = window.FRAS;

  const ACTION_TEXT = {
    blink: 'Berkedip beberapa kali',
    turn_left: 'Toleh ke KIRI lalu kembali',
    turn_right: 'Toleh ke KANAN lalu kembali',
  };
  const ACTION_SHORT = { blink: 'Berkedip', turn_left: 'Toleh kiri', turn_right: 'Toleh kanan' };
  const NEUTRAL_MS = 1500, PREP_MS = 1000, STEP_MS = 3000, INTERVAL_MS = 125;

  /** Kendali elemen status pada panel webcam. */
  class ScanUI {
    constructor(root) {
      this.root = root;
      this.badge = root.querySelector('[data-scan-badge]');
      this.instr = root.querySelector('[data-scan-instruction]');
      this.bar = root.querySelector('[data-scan-progress]');
      this.placeholder = root.querySelector('[data-scan-placeholder]');
    }
    state(kind, text) {
      this.root.classList.remove('scanning', 'ok', 'bad');
      if (kind) this.root.classList.add(kind);
      if (this.badge) {
        this.badge.className = 'badge badge-status ' + ({ scanning: 'text-bg-primary', ok: 'text-bg-success', bad: 'text-bg-danger' }[kind] || 'text-bg-secondary');
        this.badge.textContent = text;
      }
    }
    instruction(text) { if (this.instr) this.instr.textContent = text || ''; }
    progress(frac) { if (this.bar) this.bar.style.width = Math.round(Math.max(0, Math.min(1, frac)) * 100) + '%'; }
    hidePlaceholder(h) { if (this.placeholder) this.placeholder.hidden = h; }
  }

  async function captureWindow(cam, step, ms, frames, onTick) {
    const t0 = performance.now();
    let next = t0;
    while (performance.now() - t0 < ms) {
      frames.push({ s: step, i: cam.capture(0.75) });
      next += INTERVAL_MS;
      const wait = next - performance.now();
      if (wait > 0) await sleep(wait);
      if (onTick) onTick((performance.now() - t0) / ms);
    }
  }

  /** Version 1: hitung mundur singkat lalu satu frame. */
  async function scanV1(cam, ui) {
    ui.state('scanning', 'Bersiap');
    for (let n = 3; n >= 1; n--) { ui.instruction('Lihat lurus ke kamera… ' + n); ui.progress((3 - n) / 3); await sleep(700); }
    ui.state('scanning', 'Memindai');
    const image = cam.capture(0.9);
    ui.progress(1);
    ui.instruction('Mengirim…');
    return { image };
  }

  /** Version 2: challenge acak dari server. Mengembalikan payload atau melempar Error. */
  async function scanV2(cam, ui) {
    ui.state('scanning', 'Mengambil challenge');
    ui.instruction('Menyiapkan…');
    const { status, data } = await api('backend/php/api/challenge.php', {});
    if (status !== 200 || !data.ok) throw new Error(data.message || 'Gagal mengambil challenge.');
    const steps = data.steps;
    const frames = [];
    const total = NEUTRAL_MS + steps.length * (STEP_MS);
    let done = 0;
    const tick = (windowMs) => (f) => ui.progress((done + f * windowMs) / total);

    ui.state('scanning', 'Merekam');
    ui.instruction('Lihat lurus ke kamera, diam sejenak');
    await captureWindow(cam, -1, NEUTRAL_MS, frames, tick(NEUTRAL_MS));
    done += NEUTRAL_MS;

    for (let i = 0; i < steps.length; i++) {
      ui.state('scanning', 'Langkah ' + (i + 1) + '/' + steps.length);
      ui.instruction('Siap: ' + ACTION_TEXT[steps[i]]);
      await sleep(PREP_MS);
      ui.instruction(ACTION_TEXT[steps[i]]);
      await captureWindow(cam, i, STEP_MS, frames, tick(STEP_MS));
      done += STEP_MS;
    }
    ui.progress(1);
    ui.instruction('Menganalisis…');
    return { challenge_id: data.challenge_id, frames };
  }

  function scan(version, cam, ui) {
    return version === 2 ? scanV2(cam, ui) : scanV1(cam, ui);
  }

  /* ------------------------------------------------------------ hasil */
  function row(list, ok, text) {
    const li = el('li');
    li.appendChild(el('span', 'dot ' + (ok === null ? 'na' : ok ? 'ok' : 'bad')));
    li.appendChild(el('span', '', text));
    list.appendChild(li);
  }

  /** Tampilkan hasil Face Recognition + Liveness. detailed=true menampilkan angka. */
  function renderResult(box, res, version, detailed) {
    box.replaceChildren();
    box.hidden = false;
    const r = res || {};
    box.className = 'result-box ' + (r.authenticated ? 'ok' : r.technical ? 'warn' : 'bad');

    const head = el('div', 'fw-bold mb-2', r.authenticated ? 'Autentikasi BERHASIL' : r.technical ? 'Pemindaian tidak dapat diproses' : 'Autentikasi DITOLAK');
    box.appendChild(head);
    if (r.message) box.appendChild(el('div', 'mb-2', r.message));
    // Tanpa hasil wajah/liveness (kegagalan teknis, atau password salah yang sengaja
    // menyembunyikan hasil wajah): tampilkan pesan saja, jangan sebut "tidak dijalankan".
    if (!r.liveness && !r.recognition) return;

    const cols = el('div', 'row g-3');
    // Liveness
    const c1 = el('div', 'col-md-6');
    c1.appendChild(el('div', 'stat-label mb-1', 'Liveness Detection'));
    const l1 = el('ul', 'check-list');
    if (version === 1 || !r.liveness || !r.liveness.checked) {
      row(l1, null, version === 1 ? 'Tidak ada (Version 1 tidak memeriksa keaktifan)' : 'Tidak dijalankan');
    } else {
      row(l1, !!r.liveness.passed, r.liveness.passed ? 'Lolos: wajah dinilai hidup' : 'Gagal' + (r.spoofing_detected ? ' – indikasi spoofing' : ''));
      (r.liveness.steps || []).forEach((s) => row(l1, s.passed, (ACTION_SHORT[s.action] || s.action) + (s.passed ? ' terdeteksi' : ' tidak terdeteksi')));
    }
    c1.appendChild(l1);
    // Recognition
    const c2 = el('div', 'col-md-6');
    c2.appendChild(el('div', 'stat-label mb-1', 'Face Recognition'));
    const l2 = el('ul', 'check-list');
    if (!r.recognition || !r.recognition.performed) {
      row(l2, null, 'Pencocokan tidak dijalankan' + (version === 2 && r.liveness && !r.liveness.passed ? ' (liveness gagal)' : ''));
    } else {
      row(l2, !!r.recognition.match, r.recognition.match ? 'Wajah cocok dengan akun' : 'Wajah tidak cocok');
    }
    c2.appendChild(l2);
    cols.append(c1, c2);
    box.appendChild(cols);

    if (detailed) {
      const dl = el('dl', 'kv mt-3 mb-0');
      const add = (k, v) => { if (v !== undefined && v !== null) { dl.appendChild(el('dt', '', k)); dl.appendChild(el('dd', '', v)); } };
      if (r.recognition && r.recognition.performed) {
        add('Jarak cosine', r.recognition.distance);
        add('Ambang (threshold)', r.recognition.threshold);
        add('Frame dipakai', r.recognition.frames_used);
      }
      if (r.liveness && r.liveness.checked) {
        add('Kode kegagalan', r.liveness.failure_code || '-');
        const s = r.liveness.signals || {};
        if (s.texture) {
          add('Moiré ratio', s.texture.moire_ratio);
          add('Glare ratio', s.texture.glare_ratio);
          add('Ketajaman', s.texture.sharpness);
          add('Skor tekstur (0-1)', s.texture.score);
        }
        add('Frame identik', s.identical_frame_ratio);
        add('Kehadiran wajah', r.liveness.presence_ratio);
        (r.liveness.steps || []).forEach((st) => {
          if (st.action === 'blink') add('Kedip: EAR min / ambang', st.min_ear + ' / ' + st.threshold);
          if (st.peak_deg !== undefined) add(ACTION_SHORT[st.action] + ': puncak', st.peak_deg + '° (min ' + st.required_deg + '°)');
        });
      }
      box.appendChild(dl);
    }
  }

  window.FRAS = Object.assign(window.FRAS || {}, { ScanUI, scan, renderResult, ACTION_SHORT });
})();
