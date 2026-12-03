/* Halaman Login: pilih versi, username, pemindaian wajah, lalu autentikasi. */
(() => {
  'use strict';
  const { api, toast, Camera, ScanUI, scan, renderResult } = window.FRAS;

  const form = document.getElementById('login-form');
  const camRoot = document.getElementById('cam');
  const video = document.getElementById('video');
  const btnCam = document.getElementById('btn-cam');
  const btnScan = document.getElementById('btn-scan');
  const resultBox = document.getElementById('result');
  const versionNote = document.getElementById('version-note');
  const cam = new Camera(video);
  const ui = new ScanUI(camRoot);
  let busy = false;

  const version = () => Number(form.elements.version.value) === 2 ? 2 : 1;
  const NOTES = {
    1: 'Version 1 hanya mencocokkan wajah (tanpa liveness). Rentan terhadap foto/layar.',
    2: 'Version 2 meminta Anda berkedip/menoleh sesuai instruksi acak, lalu mencocokkan wajah.',
  };
  function updateNote() { versionNote.textContent = NOTES[version()]; }
  form.querySelectorAll('input[name="version"]').forEach((r) => r.addEventListener('change', updateNote));
  updateNote();

  btnCam.addEventListener('click', async () => {
    if (cam.active) return;
    btnCam.disabled = true;
    try {
      await cam.start();
      ui.hidePlaceholder(true);
      ui.state(null, 'Kamera aktif');
      ui.instruction('Posisikan wajah di dalam oval');
      btnScan.disabled = false;
    } catch (e) { toast(e.message, 'bad'); btnCam.disabled = false; }
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (busy) return;
    const username = form.elements.username.value.trim();
    if (!/^[A-Za-z0-9_.-]{3,50}$/.test(username)) { form.elements.username.classList.add('is-invalid'); toast('Masukkan username yang valid.', 'warn'); return; }
    form.elements.username.classList.remove('is-invalid');
    const password = form.elements.password.value;
    if (!password || password.length > 72) { form.elements.password.classList.add('is-invalid'); toast('Masukkan password Anda.', 'warn'); return; }
    form.elements.password.classList.remove('is-invalid');
    if (!cam.active) { toast('Aktifkan kamera terlebih dahulu.', 'warn'); return; }

    busy = true; btnScan.disabled = true; resultBox.hidden = true;
    form.querySelectorAll('input').forEach((i) => { i.disabled = true; });
    const v = version();
    try {
      const payload = await scan(v, cam, ui);
      ui.state('scanning', 'Memverifikasi');
      const { status, data } = await api('backend/php/auth/login.php', Object.assign({ version: v, username, password }, payload));
      if (data.result) renderResult(resultBox, data.result, v, false);
      if (data.ok && data.authenticated) {
        ui.state('ok', 'Berhasil'); ui.instruction('Login berhasil');
        toast(data.message, 'ok');
        cam.stop();
        setTimeout(() => { window.location.href = data.redirect; }, 1000);
        return;
      }
      ui.state('bad', 'Ditolak'); ui.instruction('');
      toast(data.message || ('Login gagal (' + status + ').'), data.code === 'technical' ? 'warn' : 'bad', 8000);
    } catch (e) {
      ui.state('bad', 'Galat'); toast(e.message || 'Terjadi kesalahan.', 'bad');
    }
    busy = false; btnScan.disabled = false;
    form.querySelectorAll('input').forEach((i) => { i.disabled = false; });
    form.elements.password.value = '';  // jangan biarkan password tertinggal di formulir setelah gagal
    ui.progress(0);
  });

  window.addEventListener('beforeunload', () => cam.stop());
})();
