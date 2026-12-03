# Face Recognition Authentication System – Face Spoofing Analysis

Aplikasi web untuk menganalisis kerentanan **Face Spoofing** dan membandingkan dua sistem:

- **Version 1 – Vulnerable**: hanya pencocokan wajah (OpenCV + DeepFace), tanpa liveness.
- **Version 2 – Improved**: liveness acak (kedip / toleh kiri / toleh kanan) + anti-spoofing, baru pencocokan.

Stack: HTML/CSS/JS + Bootstrap 5 · PHP Native · Python (Flask, OpenCV, DeepFace, MediaPipe) · MySQL · XAMPP (Windows).
Penjelasan arsitektur, kode, dan keterbatasan: **`docs/PENJELASAN.md`**.

> **Status verifikasi (jujur).** Yang sudah diuji otomatis: logika liveness (17 uji), enkripsi/validasi/challenge PHP (24 uji),
> keamanan endpoint Flask (16 uji), integrasi PHP↔Flask untuk V1 & V2 dengan *stub* DeepFace dan landmark, serta alur
> browser penuh (register → login → dashboard → riwayat → Security Testing → logout) dengan kamera palsu Chromium dan SQLite.
> **Belum diuji** di lingkungan pengembangan ini: model DeepFace/MediaPipe asli dengan wajah sungguhan, MySQL/Apache/XAMPP
> sungguhan, dan ambang liveness pada webcam Anda. Ambang adalah nilai awal dan **perlu dikalibrasi** (lihat bagian Kalibrasi).

---

## 1. Persyaratan

| Komponen | Versi |
|---|---|
| Windows 10/11 64-bit | – |
| XAMPP (Apache + MySQL/MariaDB + PHP ≥ 8.1) | ekstensi `curl`, `gd`, `openssl`, `pdo_mysql`, `mbstring` aktif (default XAMPP) |
| Python | **3.10 atau 3.11**, 64-bit (TensorFlow 2.15 & MediaPipe 0.10.14 belum mendukung 3.12+) |
| Webcam | akses lewat `http://localhost` (kamera browser butuh localhost/HTTPS) |
| Browser | Chrome / Edge / Firefox terbaru |
| Internet | sekali, untuk pip, bobot model DeepFace (~100–500 MB), dan Bootstrap CDN |

## 2. Instalasi XAMPP
1. Unduh dari <https://www.apachefriends.org>, pasang (default `C:\xampp`).
2. Buka **XAMPP Control Panel**. Jangan start dulu.

## 3. Instalasi Python
1. Unduh Python **3.11** dari <https://www.python.org/downloads/windows/>.
2. Saat instalasi centang **“Add python.exe to PATH”**.
3. Cek di Command Prompt: `python --version`.

## 4. Menempatkan proyek
Salin folder `Face-Spoofing-System` ke `C:\xampp\htdocs\` sehingga ada `C:\xampp\htdocs\Face-Spoofing-System\index.php`.

## 5. Library Python + konfigurasi (otomatis)
Klik dua kali **`setup_windows.bat`** (atau manual):

```bat
cd C:\xampp\htdocs\Face-Spoofing-System
python -m venv venv
venv\Scripts\activate
pip install -r backend\python\requirements.txt
python backend\generate_env.py
```
`generate_env.py` membuat `backend\.env` berisi **kunci API** (PHP↔Python) dan **kunci enkripsi template wajah** acak.
**Cadangkan `FACE_DATA_KEY`**: tanpa kunci ini template wajah yang sudah tersimpan tidak bisa dibaca lagi.

## 6. Database (phpMyAdmin)
1. Start **MySQL** di XAMPP Control Panel.
2. Buka <http://localhost/phpmyadmin> → tab **Import** → pilih `database\face_spoofing_db.sql` → **Import**.
   (File ini membuat database `face_spoofing_db` beserta tabel `users`, `login_logs`, `security_tests`.)
3. Kredensial default XAMPP (`root`, tanpa password) sudah sesuai. Bila berbeda, ubah `DB_USER` / `DB_PASS` di `backend\.env`.

## 7. Mengatur koneksi
Buka `backend\.env` dan periksa:

```ini
APP_BASE_URL=/Face-Spoofing-System   # sesuai nama folder di htdocs
DB_HOST=127.0.0.1
DB_NAME=face_spoofing_db
DB_USER=root
DB_PASS=
PYTHON_API_URL=http://127.0.0.1:5000
```
Pastikan folder `uploads\faces` dapat ditulis (default Windows sudah bisa).

## 8. Menjalankan
1. **Python**: klik dua kali `start_python.bat` (atau `venv\Scripts\activate` lalu `cd backend\python` dan `python app.py`).
   Pada start pertama DeepFace mengunduh bobot model, tunggu sampai muncul
   `Layanan wajah siap di http://127.0.0.1:5000`. **Biarkan jendela terbuka.**
2. **XAMPP**: start **Apache** dan **MySQL**.
3. Buka <http://localhost/Face-Spoofing-System/> (gunakan `localhost`, bukan IP LAN, agar kamera diizinkan).

## 9. Menguji aplikasi
1. **Register**: isi data, aktifkan kamera, ambil 3 foto, **Daftar**.
2. **Login (dua faktor)**: pilih Version 1 atau 2, isi username **dan password**, aktifkan kamera, **Pindai wajah & login**.
   Keduanya harus benar. Security Testing tidak meminta password (Anda sudah login) karena yang diuji hanya lapisan wajah.
   Version 2 meminta urutan acak 4 gerakan (mis. “Berkedip → Toleh kanan → Toleh kiri → Berkedip”).
3. **Security Testing** (menu sidebar setelah login): pilih versi + skenario, siapkan media uji di depan webcam, **Jalankan pengujian**.
   - Foto cetak: cetak foto wajah **Anda sendiri**.
   - Layar HP / monitor: tampilkan foto atau video Anda sendiri di perangkat lain.
   - Wajah orang lain: minta orang lain (dengan izin) menghadap webcam.
   Verdict dan statistik dihitung otomatis dan disimpan di tabel `security_tests`.
4. **Riwayat Login**: semua percobaan, termasuk pengujian, dengan status deteksi spoofing.

Saran protokol penelitian: ≥ 20 percobaan per skenario per versi, pencahayaan dan jarak konsisten, catat perangkat penampil.

## 10. Kalibrasi (penting)
Ambang liveness adalah nilai awal. Di Security Testing, panel hasil menampilkan nilai mentah
(`EAR min`, `puncak toleh`, `moiré`, `glare`, `ketajaman`, `skor tekstur`) agar Anda dapat menyetel `backend\.env`:

| Gejala | Setel |
|---|---|
| Pengguna asli gagal “berkedip tidak terdeteksi” | naikkan `EAR_ABS_THRESHOLD` (mis. 0.24) atau `EAR_REL_THRESHOLD` |
| Toleh tidak terdeteksi walau sudah menoleh | turunkan `TURN_MIN_DEG` (mis. 10) |
| Foto/layar lolos tekstur | turunkan `SPOOF_SCORE_THRESHOLD` (mis. 0.40) |
| Pengguna asli ditandai “texture_spoof” | naikkan `SPOOF_SCORE_THRESHOLD` |
| Wajah asli sering ditolak pencocokan | periksa cahaya; `FACE_COSINE_THRESHOLD` jangan diubah antar-versi |

Ubah `.env` → restart `start_python.bat`. **Jangan** membedakan `FACE_COSINE_THRESHOLD` untuk V1 dan V2 (merusak keadilan perbandingan; keduanya memang memakai satu nilai).

Opsional: aktifkan model anti-spoofing MiniFASNet bawaan DeepFace: `pip install torch`, lalu `USE_DEEPFACE_ANTISPOOF=1`.

## 11. Menjalankan uji otomatis
```bat
cd backend\python
python -m unittest discover -s tests -v
```
(Menguji logika kedip/toleh/frame statis/tekstur tanpa kamera atau TensorFlow.)

## 12. Troubleshooting

| Masalah | Solusi |
|---|---|
| “Layanan Face Recognition (Python) tidak dapat dihubungi” | `start_python.bat` belum jalan / port 5000 terpakai (ubah port di `PYTHON_API_URL`, restart keduanya). |
| “Konfigurasi belum lengkap…” | Jalankan `python backend\generate_env.py`. |
| Kamera tidak muncul | Buka lewat `http://localhost/...`, izinkan kamera di browser, tutup aplikasi lain yang memakai kamera. |
| `pip install` gagal pada tensorflow/mediapipe | Pastikan Python 3.10/3.11 64-bit. Perbarui pip. Pasang *Microsoft Visual C++ Redistributable 2015–2022*. |
| `ImportError` terkait `cv2` / “numpy.core.multiarray failed” | `pip uninstall -y opencv-python opencv-contrib-python` lalu `pip install opencv-python==4.9.0.80 opencv-contrib-python==4.9.0.80 numpy==1.26.4`. |
| “MediaPipe FaceMesh tidak tersedia” | `pip install mediapipe==0.10.14` (versi baru menghapus API `solutions`). Version 1 tetap berjalan tanpa MediaPipe. |
| SQLSTATE[HY000] [1049] Unknown database | Database belum diimpor (bagian 6). |
| Registrasi lama pertama kali | Model DeepFace diunduh/dimuat; tunggu, berikutnya cepat. |
| “Template wajah akun tidak dapat dibaca” | `FACE_DATA_KEY` berubah. Kembalikan kunci lama atau daftarkan ulang akun. |
| “Terlalu banyak percobaan gagal” | Rate-limit 5 gagal/15 menit per username. Tunggu, atau hapus baris `login_logs` yang gagal di phpMyAdmin. |
| Bootstrap tidak termuat (tanpa internet) | Letakkan `bootstrap.min.css` dan `bootstrap.bundle.min.js` (v5.3) di `frontend\assets\vendor\` dan set `USE_LOCAL_VENDOR=1`. |

## 13. Catatan penyimpangan dari contoh struktur
- `face_recognition.py` diganti **`face_recognizer.py`** agar tidak menimpa library PyPI `face_recognition`.
- `dashboard.php` dan `history.php` hanya ada di `frontend/` (logika data di `backend/php/includes/repository.php`), tidak digandakan di backend.
- Folder `version_1_vulnerable/` dan `version_2_improved/` berisi kode PHP khusus tiap versi; pasangan Python-nya ada di `backend/python/version_*/`.
- Ditambahkan tabel `security_tests` dan kolom `attempt_type`, `attempted_username`, `ip_address` pada `login_logs`.

## 14. Etika & batasan
Gunakan hanya wajah Anda sendiri atau orang yang memberi izin eksplisit. Data wajah adalah data biometrik: jaga
`.env`, jangan unggah `uploads/` atau database ke tempat publik. Aplikasi ini untuk demonstrasi/penelitian lokal
(HTTP di localhost); untuk penggunaan nyata wajib HTTPS, hardening server, dan evaluasi PAD resmi (ISO/IEC 30107-3).
