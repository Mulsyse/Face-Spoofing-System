# Penjelasan Sistem, Kode, dan Alur

Dokumen ini menjawab butir 1–12 pada brief proyek. Bahasa dibuat sederhana dan bertahap.

---

## 1. Fungsi setiap folder dan file

```
Face-Spoofing-System/
├── index.php                  → mengarahkan ke frontend/
├── .htaccess                  → blokir akses web ke .env, .py, .sql, .md
├── setup_windows.bat          → venv + pip install + buat .env
├── start_python.bat           → menjalankan layanan Python
├── README.md                  → panduan instalasi & menjalankan
├── database/face_spoofing_db.sql        → skema MySQL (impor via phpMyAdmin)
├── backend/
│   ├── .env.example / generate_env.py   → konfigurasi + pembuat kunci rahasia acak
│   ├── php/
│   │   ├── config/        config.php (baca .env), database.php (PDO MySQL)
│   │   ├── includes/      logika bersama (lihat bagian 2)
│   │   ├── auth/          register.php, login.php, logout.php
│   │   └── api/           challenge.php, face_image.php, security_test.php, security_stats.php
│   └── python/
│       ├── app.py                   → server Flask (endpoint /enroll, /v1/authenticate, /v2/authenticate)
│       ├── config.py, errors.py     → konfigurasi & jenis error
│       ├── image_utils.py           → dekode/validasi gambar base64
│       ├── face_detection.py        → pilih 1 wajah, cek ukuran
│       ├── face_recognizer.py       → embedding DeepFace + jarak cosine (DIPAKAI V1 & V2)
│       ├── landmark_tracker.py      → MediaPipe FaceMesh (khusus V2)
│       ├── liveness_detection.py    → aturan kedip/toleh/frame statis/tekstur (khusus V2)
│       ├── texture_analysis.py      → moiré, glare, ketajaman, frame identik
│       ├── version_1_vulnerable/pipeline.py   → alur V1
│       ├── version_2_improved/pipeline.py     → alur V2
│       └── tests/test_liveness_logic.py       → uji otomatis
├── frontend/
│   ├── index.php, register.php, login.php, dashboard.php, history.php, security.php
│   ├── partials/layout.php      → kerangka HTML, sidebar, panel kamera
│   └── assets/css/app.css, assets/js/{common,camera,scan,register,login,security}.js
├── version_1_vulnerable/        → config.php + authenticator.php (sisi PHP V1)
├── version_2_improved/          → config.php + authenticator.php (sisi PHP V2)
├── uploads/faces/               → foto profil (diblokir .htaccess; hanya lewat api/face_image.php)
└── docs/PENJELASAN.md           → dokumen ini
```

## 2. Fungsi setiap file PHP

| File | Fungsi |
|---|---|
| `config/config.php` | Membaca `backend/.env`, mendefinisikan konstanta (BASE_URL, batas rate-limit, dll). |
| `config/database.php` | `db()` → koneksi PDO MySQL dengan prepared statements asli. |
| `includes/bootstrap.php` | Dimuat di awal tiap halaman/endpoint: memuat semua modul, menangani exception tanpa membocorkan detail, memeriksa kunci, mengirim header keamanan, memulai session. |
| `includes/http.php` | `e()` (escape HTML), `json_out()`, `read_json_body()` (batas ukuran, validasi), CSRF token, header CSP/X-Frame-Options. |
| `includes/session.php` | Session aman (HttpOnly, SameSite=Strict, strict mode, timeout 30 menit), `login_user()` dengan `session_regenerate_id`, guard `require_login_*`. |
| `includes/repository.php` | Semua query SQL (prepared): pengguna, log login, rate-limit, riwayat, hasil uji. |
| `includes/crypto.php` | Enkripsi template wajah AES-256-GCM (username sebagai AAD). |
| `includes/image_validation.php` | Validasi data-URL gambar (jenis, ukuran byte, dimensi), simpan foto profil ter-*re-encode* dengan nama acak. |
| `includes/face_client.php` | Klien cURL ke Flask (hanya localhost, header `X-API-Key`, daftar putih path). |
| `includes/challenge.php` | Membuat/menghanguskan challenge liveness acak (sekali pakai, 90 detik). |
| `includes/face_auth.php` | `run_face_auth()` – orkestrasi autentikasi wajah, dipakai login dan pengujian; `public_result()` menyaring keluaran untuk browser. |
| `includes/scenarios.php` | Daftar skenario uji, teks harapan per versi, dan verdict otomatis. |
| `includes/stats.php` | Statistik: Face Recognition (TAR/FRR/FAR) dan PAD (APCER, deteksi, BPCER) – dipisah. |
| `auth/register.php` | Validasi form → enroll wajah ke Python → enkripsi template → simpan user. |
| `auth/login.php` | Validasi → rate-limit → `run_face_auth()` → catat log → buat session bila berhasil. |
| `auth/logout.php` | Hanya POST+CSRF; mencatat `logout_time`; menghancurkan session; redirect ke login. |
| `api/challenge.php` | Menerbitkan challenge V2. |
| `api/face_image.php` | Menyajikan foto profil **milik pengguna yang login saja** (tanpa parameter id). |
| `api/security_test.php` | Menjalankan satu pengujian pada akun sendiri; menyimpan hasil dan verdict. |
| `api/security_stats.php` | Statistik agregat + pengujian terbaru milik sendiri. |
| `version_*/config.php`, `version_*/authenticator.php` | Konfigurasi dan penyusun permintaan khusus tiap versi (tidak bercampur). |

## 3. Fungsi setiap file Python

| File | Fungsi |
|---|---|
| `app.py` | Flask, bind **127.0.0.1**, wajib `X-API-Key` (perbandingan waktu-konstan), batas ukuran request, validasi semua input, error umum tanpa jejak stack. |
| `face_recognizer.py` | `embed()` (DeepFace.represent, Facenet512, detektor OpenCV) dan `compare()` (jarak cosine minimum ke template, median antar-probe). **Modul yang sama untuk V1 dan V2.** |
| `face_detection.py` | Menolak jika tak ada wajah, banyak wajah, atau terlalu kecil (< `MIN_FACE_PX`). |
| `landmark_tracker.py` | MediaPipe FaceMesh 468 titik; dimuat malas agar V1 tetap jalan tanpa MediaPipe. |
| `liveness_detection.py` | EAR (kedip), yaw (toleh), evaluasi challenge, gabungan keputusan liveness. |
| `texture_analysis.py` | Sinyal anti-spoofing berbasis citra. |
| `version_1_vulnerable/pipeline.py` | Deteksi → embedding → cocokkan. Selesai. |
| `version_2_improved/pipeline.py` | Liveness → (jika lolos) embedding frame frontal → cocokkan. |
| `tests/test_liveness_logic.py` | 17 uji deterministik. |

## 4. Database dan relasi

- **users** (`id` PK, `username` UNIQUE): `password` = `password_hash()`; `face_data` = template wajah **terenkripsi** (bukan gambar); `face_image_path` = nama file acak.
- **login_logs** (`user_id` FK → users, `ON DELETE SET NULL`): satu baris per percobaan autentikasi. `user_id` boleh NULL agar percobaan dengan username tak dikenal tetap tercatat (`attempted_username`). `attempt_type` membedakan `normal_login` dan `test_*`.
- **security_tests** (`user_id` FK → users `CASCADE`; `login_log_id` FK → login_logs `SET NULL`): hasil tiap skenario: diterima/ditolak, spoofing terdeteksi, liveness lolos, jarak wajah, verdict.

Relasi: `users 1 ── N login_logs`, `users 1 ── N security_tests`, `login_logs 1 ── 0..1 security_tests`.

## 5. Cara kerja Face Recognition

1. **Deteksi**: OpenCV (lewat DeepFace) mencari wajah dan meluruskannya.
2. **Embedding**: model **Facenet512** mengubah wajah menjadi vektor 512 angka. Wajah orang yang sama menghasilkan vektor yang berdekatan.
3. **Jarak cosine**: `1 − cos(a, b)`. Makin kecil makin mirip.
4. **Keputusan**: diterima jika jarak ≤ `FACE_COSINE_THRESHOLD` (0,30; nilai rekomendasi DeepFace untuk Facenet512+cosine).
5. **Enrollment**: 3 foto saat registrasi → 3 template. Pada login, jarak = yang terkecil ke ketiga template. Ketiga foto harus saling konsisten (satu orang).

Ini mengukur **“siapa”**, bukan **“apakah hidup”**.

## 6. Cara kerja Face Spoofing (Presentation Attack)

Penyerang tidak meretas sistem, melainkan **menyodorkan media palsu ke kamera**:

| Serangan | Cara | Mengapa V1 bisa tertipu |
|---|---|---|
| Foto cetak | Foto wajah korban dicetak | Embedding foto hampir sama dengan wajah asli → jarak ≤ ambang |
| Layar HP / monitor | Foto/video di layar | Sama; kamera hanya melihat gambar wajah |
| Video rekaman | Rekaman korban diputar | Gerakan alami, tetapi V1 tidak memeriksa gerakan |

V1 hanya bertanya “mirip dengan template?”. Karena foto korban memang mirip, jawabannya “ya”. Itulah kerentanannya, dan ia **hanya** ada pada keputusan wajah (database, password, session tetap aman).

## 7. Cara kerja Liveness Detection (Version 2) dan keterbatasannya

**Pertahanan berlapis** (semua harus lolos sebelum identitas dicocokkan):

1. **Challenge acak dari server** – 4 langkah dari {kedip, toleh kiri, toleh kanan}, tanpa pengulangan berurutan, ketiganya selalu muncul (18 kemungkinan). Terikat session, sekali pakai, kedaluwarsa 90 dtk. Foto tak bisa merespons; video lama jarang cocok dengan urutan baru.
2. **Kedip** – *Eye Aspect Ratio* (EAR) dari landmark mata: `(|p2−p6|+|p3−p5|)/(2|p1−p4|)`. Kedip sah = EAR turun di bawah ambang **lalu pulih**, dengan frame terbuka sebelum dan sesudah, dan bukan sekadar derau satu frame atau mata terpejam lama.
3. **Toleh** – yaw diperkirakan dari posisi ujung hidung di antara tepi wajah, dibandingkan dengan yaw netral pengguna; perlu ≥ `TURN_MIN_DEG` pada ≥ 2 frame. Arah salah = gagal.
4. **Frame statis** – selisih piksel antar-frame hampir nol (> 50% pasangan) menandakan gambar yang disuntikkan berulang (mis. kamera virtual).
5. **Tekstur** – moiré (puncak periodik pada spektrum frekuensi: piksel layar/halftone), glare (pantulan jenuh), ketajaman rendah (rekam-ulang). Digabung menjadi skor 0–1 dengan ambang.
6. **Opsional** – model MiniFASNet bawaan DeepFace (`USE_DEEPFACE_ANTISPOOF=1`, butuh PyTorch).
7. **Baru kemudian pencocokan identitas**, memakai frame frontal paling tajam dan modul yang sama dengan V1.

Kegagalan **teknis** (wajah tak terlihat, > 1 wajah, mata tak terdeteksi) dibedakan dari **keputusan keamanan** (gerakan salah, statis, tekstur). Yang pertama tidak dihitung sebagai “spoofing terdeteksi” dan tidak masuk statistik.

### Keterbatasan (wajib dipahami)
- **Tidak kebal.** Deepfake/face-swap real-time, avatar yang dikendalikan penyerang, video yang direspons manual secara live, dan injeksi kamera virtual yang cerdas dapat lolos.
- Hanya 18 kemungkinan urutan challenge → penyerang yang merekam banyak sesi atau memiliki video semua kombinasi dapat mencoba; pertimbangkan challenge lebih panjang untuk penggunaan nyata.
- Sinyal tekstur adalah **heuristik**: layar beresolusi tinggi, cetakan matte, atau kamera yang sangat halus dapat menurunkan deteksi; pencahayaan buruk/kamera murah dapat menimbulkan salah tolak.
- Estimasi yaw kasar (bukan pose 3D penuh); kacamata tebal atau rambut menutupi mata mempengaruhi kedip.
- Ambang perlu **dikalibrasi** per perangkat; sampel kecil hanya indikatif.
- Standar industri (ISO/IEC 30107-3, iBeta PAD) menuntut evaluasi independen jauh lebih besar.
- Pemrosesan di server; frame dikirim dari browser sehingga klien yang dikendalikan penyerang dapat mengirim frame apa pun (itu sebabnya liveness dianalisis di server dan challenge diterbitkan server).

## 8. Cara PHP berkomunikasi dengan Python

```
Browser ──JSON──▶ PHP ──cURL JSON (X-API-Key)──▶ Flask 127.0.0.1:5000
                  │                                  │
                  │◀──── JSON hasil (tanpa gambar) ──┘
```
- **Tanpa `exec()`/`shell_exec()`**: tidak ada input pengguna yang menjadi perintah.
- Python bind ke `127.0.0.1`, semua endpoint (kecuali `/health` minimal) wajib `X-API-Key`.
- PHP mengirim **template yang sudah didekripsi** per permintaan; Python tidak menyentuh database dan tidak menyimpan apa pun.
- PHP hanya memanggil path dari daftar putih (`/enroll`, `/v1/authenticate`, `/v2/authenticate`).
- Kegagalan layanan → hasil “teknis”, **tidak pernah** dianggap autentikasi berhasil.

## 9. Alur registrasi

1. Pengguna mengisi nama, username, password, konfirmasi → validasi klien dan server.
2. Webcam mengambil **3 foto** (hitung mundur, variasi kemiringan kepala kecil).
3. Browser → `auth/register.php` (JSON + CSRF).
4. PHP memvalidasi tiap gambar (JPEG/PNG, ≤ 2 MB, dimensi wajar) dan memeriksa username belum dipakai.
5. PHP → Python `/enroll`: deteksi wajah di tiga foto, cek konsistensi, hitung 3 embedding.
6. PHP mengenkripsi embedding (AES-256-GCM), menyimpan foto profil ter-*re-encode* (nama acak), `password_hash()` password, `INSERT` user.
7. Redirect ke login.

## 10. Alur login dengan password + wajah

Login adalah **dua faktor**: password (`password_verify`) **dan** wajah. Keduanya wajib benar. Pemeriksaan wajah tetap dijalankan walau password salah, supaya waktu respons tidak membocorkan benar-tidaknya password; bila password salah, hasil wajah **tidak ditampilkan** (faktor mana yang gagal tidak dibuka). Kegagalan password dihitung pada rate-limit. Security Testing sengaja tidak meminta password karena menguji lapisan wajah saja pada akun yang sedang login.

**V1:** username + password → hitung mundur → 1 frame → PHP → Python `/v1/authenticate` → cocok? → session.

**V2:** username + password → `api/challenge.php` (urutan acak) → rekam ± 100 frame (netral lalu tiap aksi) → PHP memvalidasi (challenge sah/sekali pakai, jumlah/format frame) → Python `/v2/authenticate`: landmark → liveness → bila lolos, pencocokan → hasil.

Keduanya: rate-limit (5 gagal/15 mnt per username; 20 per IP), setiap percobaan dicatat di `login_logs`, sukses → `session_regenerate_id` dan redirect dashboard. Username tak dikenal diberi respons umum dengan jeda acak (mengurangi *user enumeration*). Respons login **tidak** memuat jarak/ambang/sinyal agar tidak membantu penyetelan serangan; angka lengkap hanya di Security Testing.

## 11. Perbedaan Version 1 dan Version 2

| Aspek | Version 1 | Version 2 |
|---|---|---|
| Input | 1 gambar | ± 100 frame + challenge acak |
| Liveness | Tidak ada | Kedip/toleh acak, frame statis, tekstur, (opsional model) |
| Pencocokan | Facenet512, cosine, 0,30 | **Sama persis** |
| Foto/layar/video | Berpotensi diterima | Diharapkan ditolak (tidak dijamin) |
| Deteksi spoofing | Selalu “tidak” | Dilaporkan per percobaan |
| Biaya | Cepat (~detik) | Lebih lama (~15–20 dtk rekam) |
| Kerentanan lain | Tidak ada | Tidak ada |

## 12. Cara melakukan pengujian

1. Daftar akun sendiri, login (versi bebas).
2. Menu **Security Testing**, pilih versi (V1/V2), skenario, aktifkan kamera, siapkan media uji, **Jalankan pengujian**.
3. Hasil tampil otomatis: verdict (mis. “SERANGAN BERHASIL – sistem rentan” / “Serangan terdeteksi dan ditolak”), angka mentah (jarak, EAR, puncak toleh, skor tekstur), dan statistik terbarui.
4. Ulangi ≥ 20× per skenario per versi untuk gambaran yang berarti.
5. Baca statistik:
   - **Face Recognition Accuracy** → TAR (asli diterima), FRR (asli ditolak), FAR (orang lain diterima), akurasi.
   - **PAD Performance** → APCER (serangan **lolos**), tingkat deteksi spoofing, tingkat penolakan serangan, BPCER (asli ditolak liveness).
   - Dua kelompok ini **tidak boleh disamakan**: sistem dengan akurasi pengenalan 99% bisa memiliki APCER 100%.
6. Pengujian dengan kegagalan teknis (wajah tak terbaca) dicatat di riwayat tetapi **tidak** masuk statistik.

### Keamanan aplikasi (ringkasan)
Password `password_hash/verify` · prepared statements · session HttpOnly/SameSite=Strict/strict mode/regenerate/timeout ·
CSRF token pada semua POST · validasi input & gambar (jenis, ukuran, dimensi, re-encode) · CSP, X-Frame-Options, nosniff ·
guard login pada dashboard/riwayat/pengujian · endpoint Python hanya localhost + API key · foto wajah di folder yang ditutup `.htaccess` dan hanya lewat endpoint pemilik · template wajah terenkripsi ·
respons API tanpa gambar/embedding · rate-limit login.
Batasan: HTTP di localhost (produksi wajib HTTPS), rate-limit per username dapat disalahgunakan untuk mengunci akun orang lain, `.htaccess` hanya berlaku di Apache.
