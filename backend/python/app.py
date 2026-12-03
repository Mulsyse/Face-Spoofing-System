"""Layanan Face Recognition (Flask) – hanya untuk dipanggil oleh PHP.

Keamanan:
  * Bind ke 127.0.0.1 saja (tidak bisa diakses dari jaringan).
  * Semua endpoint (kecuali /health) wajib header X-API-Key.
  * Tidak pernah menjalankan perintah shell dan tidak menulis input pengguna ke disk.
  * Ukuran request dibatasi; semua input divalidasi; error tidak membocorkan detail.
  * Respons tidak memuat gambar ataupun embedding (kecuali /enroll yang memang
    mengembalikan template untuk dienkripsi PHP).

Jalankan:  python app.py
"""
from __future__ import annotations

import hmac
import logging
import sys
from functools import wraps
from typing import Any, Callable, List, Tuple

import numpy as np
from flask import Flask, jsonify, request

import config
from errors import ImageError, ServiceError
from face_recognizer import FaceRecognizer
from image_utils import decode_b64_image
from landmark_tracker import LandmarkTracker
from liveness_detection import ACTIONS
from version_1_vulnerable import pipeline as v1_pipeline
from version_2_improved import pipeline as v2_pipeline

log = logging.getLogger("face-api")

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = config.MAX_REQUEST_BYTES
app.config["JSON_SORT_KEYS"] = False

recognizer = FaceRecognizer()
tracker = LandmarkTracker()


# ------------------------------------------------------------------ helpers
def _error(code: str, message: str, status: int, technical: bool = True):
    return jsonify(ok=False, code=code, message=message, technical=technical), status


def api(fn: Callable[..., Any]) -> Callable[..., Any]:
    """Wajib API key + terjemahkan exception menjadi JSON yang aman."""

    @wraps(fn)
    def wrapper(*args: Any, **kwargs: Any):
        sent = request.headers.get("X-API-Key", "")
        if not config.API_KEY or not hmac.compare_digest(sent.encode(), config.API_KEY.encode()):
            return _error("unauthorized", "Unauthorized", 401, technical=True)
        try:
            return fn(*args, **kwargs)
        except ServiceError as exc:
            return _error(exc.code, exc.message, exc.status, exc.technical)
        except Exception:  # noqa: BLE001
            log.exception("Kesalahan tak terduga pada %s", request.path)
            return _error("internal_error", "Terjadi kesalahan pada layanan wajah.", 500)

    return wrapper


def _json_body() -> dict:
    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        raise ServiceError("bad_request", "Body JSON tidak valid.", status=400)
    return data


def _parse_templates(raw: Any) -> List[np.ndarray]:
    if not isinstance(raw, list) or not (1 <= len(raw) <= config.MAX_TEMPLATES):
        raise ServiceError("bad_request", "Template wajah tidak valid.", status=400)
    out: List[np.ndarray] = []
    for item in raw:
        if not isinstance(item, list) or not (64 <= len(item) <= 4096):
            raise ServiceError("bad_request", "Template wajah tidak valid.", status=400)
        try:
            arr = np.asarray(item, dtype=np.float32)
        except (TypeError, ValueError):
            raise ServiceError("bad_request", "Template wajah tidak valid.", status=400) from None
        if not np.all(np.isfinite(arr)) or (out and arr.shape != out[0].shape):
            raise ServiceError("bad_request", "Template wajah tidak valid.", status=400)
        out.append(arr)
    return out


def _parse_frames(raw: Any, n_steps: int) -> List[Tuple[int, np.ndarray]]:
    if not isinstance(raw, list) or not (config.LIVENESS_MIN_FRAMES <= len(raw) <= config.LIVENESS_MAX_FRAMES):
        raise ServiceError("bad_request", "Jumlah frame tidak valid.", status=400)
    frames: List[Tuple[int, np.ndarray]] = []
    for item in raw:
        if not isinstance(item, dict):
            raise ServiceError("bad_request", "Format frame tidak valid.", status=400)
        step = item.get("s")
        if not isinstance(step, int) or isinstance(step, bool) or not (-1 <= step < n_steps):
            raise ServiceError("bad_request", "Indeks langkah frame tidak valid.", status=400)
        frames.append((step, decode_b64_image(item.get("i"))))
    return frames


# ------------------------------------------------------------------- routes
@app.get("/health")
def health():
    return jsonify(status="ok")  # sengaja minimal: tanpa detail konfigurasi


@app.post("/enroll")
@api
def enroll():
    data = _json_body()
    images = data.get("images")
    if not isinstance(images, list) or len(images) != config.ENROLL_IMAGE_COUNT:
        raise ServiceError("bad_request", f"Dibutuhkan tepat {config.ENROLL_IMAGE_COUNT} gambar.", status=400)

    embeddings = [recognizer.embed(decode_b64_image(raw))["embedding"] for raw in images]

    for i in range(len(embeddings)):
        for j in range(i + 1, len(embeddings)):
            if recognizer.cosine_distance(embeddings[i], embeddings[j]) > config.COSINE_THRESHOLD:
                raise ServiceError(
                    "inconsistent_faces",
                    "Wajah pada ketiga foto tidak konsisten. Ulangi pengambilan foto (satu orang saja).",
                )
    return jsonify(
        ok=True,
        model=config.MODEL_NAME,
        dimension=int(embeddings[0].shape[0]),
        embeddings=[[round(float(x), 6) for x in e] for e in embeddings],
    )


@app.post("/v1/authenticate")
@api
def authenticate_v1():
    data = _json_body()
    image = decode_b64_image(data.get("image"))
    templates = _parse_templates(data.get("templates"))
    result = v1_pipeline.authenticate(recognizer, image, templates)
    return jsonify(ok=True, **result)


@app.post("/v2/authenticate")
@api
def authenticate_v2():
    data = _json_body()
    steps = data.get("steps")
    if (
        not isinstance(steps, list)
        or not (1 <= len(steps) <= 6)
        or any(s not in ACTIONS for s in steps)
    ):
        raise ServiceError("bad_request", "Daftar langkah challenge tidak valid.", status=400)
    frames = _parse_frames(data.get("frames"), len(steps))
    templates = _parse_templates(data.get("templates"))
    result = v2_pipeline.authenticate(recognizer, tracker, steps, frames, templates)
    return jsonify(ok=True, **result)


@app.errorhandler(413)
def too_large(_exc):
    return _error("payload_too_large", "Permintaan terlalu besar.", 413)


@app.errorhandler(404)
def not_found(_exc):
    return _error("not_found", "Endpoint tidak ditemukan.", 404)


@app.errorhandler(405)
def not_allowed(_exc):
    return _error("method_not_allowed", "Metode tidak diizinkan.", 405)


# --------------------------------------------------------------------- main
def main() -> int:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    if not config.API_KEY or config.API_KEY.startswith("GANTI"):
        print("[!] FACE_API_KEY belum diatur. Jalankan:  python backend/generate_env.py")
        return 1

    print(f"[i] Memuat model {config.MODEL_NAME} (pertama kali bisa mengunduh bobot, mohon tunggu)...")
    recognizer.warmup()
    print(f"[ok] Layanan wajah siap di http://{config.HOST}:{config.PORT}  (hanya localhost)")

    try:
        from waitress import serve

        serve(app, host=config.HOST, port=config.PORT, threads=4)
    except ImportError:
        print("[i] waitress tidak terpasang; memakai server pengembangan Flask.")
        app.run(host=config.HOST, port=config.PORT, threaded=True, debug=False)
    return 0


if __name__ == "__main__":
    sys.exit(main())
