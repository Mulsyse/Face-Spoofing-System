"""Konfigurasi layanan Python.

Nilai dibaca dari backend/.env (file yang sama dengan PHP) atau dari environment
variable. Environment variable yang sudah ada diprioritaskan.
"""
from __future__ import annotations

import os
from pathlib import Path
from urllib.parse import urlparse

_BACKEND_DIR = Path(__file__).resolve().parent.parent


def _load_env_file() -> None:
    candidates = []
    if os.environ.get("FACE_ENV_FILE"):
        candidates.append(Path(os.environ["FACE_ENV_FILE"]))
    candidates.append(_BACKEND_DIR / ".env")
    for path in candidates:
        if not path.is_file():
            continue
        for raw in path.read_text(encoding="utf-8").splitlines():
            line = raw.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            key, value = line.split("=", 1)
            os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))
        break


_load_env_file()


def _str(name: str, default: str = "") -> str:
    return os.environ.get(name, default)


def _float(name: str, default: float) -> float:
    try:
        return float(os.environ.get(name, default))
    except (TypeError, ValueError):
        return default


def _int(name: str, default: int) -> int:
    try:
        return int(float(os.environ.get(name, default)))
    except (TypeError, ValueError):
        return default


def _bool(name: str, default: bool = False) -> bool:
    value = os.environ.get(name)
    if value is None:
        return default
    return value.strip().lower() in {"1", "true", "yes", "on"}


# --- Server -----------------------------------------------------------------
API_KEY = _str("FACE_API_KEY")
_url = urlparse(_str("PYTHON_API_URL", "http://127.0.0.1:5000"))
HOST = "127.0.0.1"  # sengaja dikunci: layanan ini hanya untuk PHP di mesin yang sama
PORT = _url.port or 5000
MAX_REQUEST_BYTES = 32 * 1024 * 1024
MAX_IMAGE_BYTES = 2 * 1024 * 1024  # ukuran gambar setelah base64 didekode
MAX_IMAGE_SIDE = 1920
MIN_IMAGE_SIDE = 120

# --- Face Recognition (dipakai SAMA oleh V1 dan V2) ---------------------------
MODEL_NAME = _str("FACE_MODEL", "Facenet512")
DETECTOR_BACKEND = _str("FACE_DETECTOR", "opencv")
COSINE_THRESHOLD = _float("FACE_COSINE_THRESHOLD", 0.30)
MIN_FACE_PX = _int("MIN_FACE_PX", 80)
ENROLL_IMAGE_COUNT = 3
MAX_TEMPLATES = 10

# --- Liveness Detection (hanya V2) --------------------------------------------
LIVENESS_MIN_FRAMES = 24
LIVENESS_MAX_FRAMES = 200
FACE_PRESENCE_MIN_RATIO = 0.70
MULTI_FACE_MAX_RATIO = 0.10

EAR_ABS_THRESHOLD = _float("EAR_ABS_THRESHOLD", 0.22)
EAR_REL_THRESHOLD = _float("EAR_REL_THRESHOLD", 0.75)
EAR_MIN_BASELINE = 0.12
BLINK_MAX_RUN_FRAMES = 8

TURN_MIN_DEG = _float("TURN_MIN_DEG", 14.0)
TURN_MIN_FRAMES = 2
FRONTAL_MAX_DEG = 10.0

# Selisih piksel rata-rata antar-frame berurutan. Derau sensor webcam asli setelah di-downscale
# ~0.4-0.7, sedangkan gambar yang disuntikkan (kamera virtual) ~0. Ambang rendah = hindari salah tuduh.
IDENTICAL_FRAME_MAD = 0.15
IDENTICAL_FRAME_RATIO_MAX = 0.5

# Normalisasi sinyal tekstur -> skor kecurigaan 0..1 (nilai awal, perlu kalibrasi)
MOIRE_RATIO_LOW = 10.0
MOIRE_RATIO_HIGH = 25.0
GLARE_RATIO_LOW = 0.02
GLARE_RATIO_HIGH = 0.10
SHARPNESS_BAD = 15.0
SHARPNESS_GOOD = 60.0
TEXTURE_WEIGHTS = {"moire": 0.6, "glare": 0.2, "blur": 0.2}
SPOOF_SCORE_THRESHOLD = _float("SPOOF_SCORE_THRESHOLD", 0.50)
TEXTURE_SAMPLE_FRAMES = 8

USE_DEEPFACE_ANTISPOOF = _bool("USE_DEEPFACE_ANTISPOOF", False)
V2_MATCH_FRAMES = max(1, _int("V2_MATCH_FRAMES", 3))
