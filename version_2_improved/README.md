# Version 2 – Improved Face Recognition

Folder ini berisi implementasi sisi PHP untuk Version 2; sisi Python ada di
`backend/python/version_2_improved/pipeline.py` dan `backend/python/liveness_detection.py`.

| File | Fungsi |
|---|---|
| `config.php` | Metadata versi dan endpoint Python (`/v2/authenticate`). |
| `authenticator.php` | Mengonsumsi challenge acak (sekali pakai) dan menyusun permintaan: **rangkaian frame** + template. |

**Alur:** challenge acak dari server → rekam frame per langkah → landmark → liveness
(kedip, toleh, frame statis, tekstur layar/foto) → **jika lolos** → embedding frame frontal → pencocokan
dengan modul, model, dan threshold yang **sama persis** dengan Version 1.

**Keterbatasan:** tidak kebal terhadap deepfake real-time, injeksi kamera virtual, atau video yang
direspons manual. Lihat `docs/PENJELASAN.md` bagian 7.
