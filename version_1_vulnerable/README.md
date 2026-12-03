# Version 1 – Vulnerable Face Recognition

Folder ini berisi implementasi sisi PHP untuk Version 1; sisi Python ada di
`backend/python/version_1_vulnerable/pipeline.py`.

| File | Fungsi |
|---|---|
| `config.php` | Metadata versi dan endpoint Python (`/v1/authenticate`). |
| `authenticator.php` | Menyusun permintaan: **satu gambar** + template wajah. Tidak ada challenge. |

**Alur:** gambar → deteksi wajah → embedding (Facenet512) → jarak cosine ke template → diterima jika ≤ threshold.

**Yang sengaja tidak ada:** liveness (kedip/toleh), anti-spoofing tekstur/model, pemeriksaan media statis.
Akibatnya foto cetak, layar HP, atau monitor yang cukup mirip akan diterima.

**Batas simulasi:** kerentanan hanya pada autentikasi wajah. Password tetap di-hash, query tetap
prepared statements, session tetap aman, dan rate-limit login tetap aktif.
