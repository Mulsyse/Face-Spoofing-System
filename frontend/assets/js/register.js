/* Halaman Register: formulir + pengambilan 3 foto wajah, lalu kirim ke server. */
(() => {
  'use strict';
  const { api, el, toast, sleep, Camera, ScanUI } = window.FRAS;

  const form = document.getElementById('reg-form');
  const camRoot = document.getElementById('cam');
  const video = document.getElementById('video');
  const btnCam = document.getElementById('btn-cam');
  const btnShots = document.getElementById('btn-shots');
  const btnSubmit = document.getElementById('btn-submit');
  const thumbs = document.getElementById('thumbs');
  const cam = new Camera(video);
  const ui = new ScanUI(camRoot);
  let photos = [];
  let busy = false;

  function setFieldError(name, msg) {
    const input = form.elements[name];
    const fb = document.querySelector('[data-error-for="' + name + '"]');
    if (!input || !fb) return;
    input.classList.toggle('is-invalid', !!msg);
    fb.textContent = msg || '';
  }

  function clientValidate() {
    const v = Object.fromEntries(new FormData(form).entries());
    let ok = true;
    const rules = {
      name: [/^[\p{L}\p{M}][\p{L}\p{M} .'-]{1,99}$/u.test((v.name || '').trim()), 'Nama lengkap 2-100 karakter (huruf, spasi, titik, apostrof, strip).'],
      username: [/^[A-Za-z0-9_.-]{3,50}$/.test((v.username || '').trim()), 'Username 3-50 karakter: huruf, angka, titik, underscore, strip.'],
      password: [(v.password || '').length >= 8 && (v.password || '').length <= 72 && /[A-Za-z]/.test(v.password) && /\d/.test(v.password), 'Password 8-72 karakter dan mengandung huruf serta angka.'],
      password_confirm: [v.password === v.password_confirm && !!v.password_confirm, 'Konfirmasi password tidak sama.'],
    };
    Object.entries(rules).forEach(([k, [valid, msg]]) => { setFieldError(k, valid ? '' : msg); if (!valid) ok = false; });
    return ok;
  }

  function refreshSubmit() { btnSubmit.disabled = busy || photos.length !== 3; }

  btnCam.addEventListener('click', async () => {
    if (cam.active) return;
    btnCam.disabled = true;
    try {
      await cam.start();
      ui.hidePlaceholder(true);
      ui.state(null, 'Kamera aktif');
      ui.instruction('Posisikan wajah di dalam oval');
      btnShots.disabled = false;
    } catch (e) {
      toast(e.message, 'bad');
      btnCam.disabled = false;
    }
  });

  btnShots.addEventListener('click', async () => {
    if (!cam.active || busy) return;
    busy = true; btnShots.disabled = true; refreshSubmit();
    photos = []; thumbs.replaceChildren();
    const hints = ['Lihat lurus ke kamera', 'Miringkan kepala sedikit ke kiri', 'Miringkan kepala sedikit ke kanan'];
    for (let i = 0; i < 3; i++) {
      ui.state('scanning', 'Foto ' + (i + 1) + '/3');
      for (let n = 3; n >= 1; n--) { ui.instruction(hints[i] + ' … ' + n); await sleep(700); }
      const shot = cam.capture(0.9);
      photos.push(shot);
      const img = el('img'); img.src = shot; img.alt = 'Foto ' + (i + 1);
      thumbs.appendChild(img);
      ui.progress((i + 1) / 3);
    }
    ui.state('ok', '3 foto siap');
    ui.instruction('Selesai. Periksa foto lalu tekan Daftar.');
    busy = false; btnShots.disabled = false; btnShots.textContent = 'Ulangi pengambilan foto';
    refreshSubmit();
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (busy) return;
    if (!clientValidate()) { toast('Periksa kembali isian formulir.', 'warn'); return; }
    if (photos.length !== 3) { toast('Ambil 3 foto wajah terlebih dahulu.', 'warn'); return; }
    busy = true; refreshSubmit();
    btnSubmit.textContent = 'Memproses wajah…';
    ui.state('scanning', 'Memproses');
    const v = Object.fromEntries(new FormData(form).entries());
    const { status, data } = await api('backend/php/auth/register.php', {
      name: v.name.trim(), username: v.username.trim(), password: v.password, password_confirm: v.password_confirm, images: photos,
    });
    if (data.ok) {
      ui.state('ok', 'Berhasil');
      toast(data.message, 'ok');
      cam.stop();
      setTimeout(() => { window.location.href = data.redirect; }, 900);
      return;
    }
    ui.state('bad', 'Gagal');
    if (data.errors) Object.entries(data.errors).forEach(([k, m]) => setFieldError(k, m));
    toast(data.message || ('Registrasi gagal (' + status + ').'), 'bad', 8000);
    busy = false; btnSubmit.textContent = 'Daftar'; refreshSubmit();
  });

  window.addEventListener('beforeunload', () => cam.stop());
  refreshSubmit();
})();
