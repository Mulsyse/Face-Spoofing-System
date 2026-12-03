"""Sinyal anti-spoofing berbasis citra (heuristik, TIDAK sempurna).

Sinyal yang dihitung (per wajah, lalu diambil median antar-frame):
  * moire_ratio  : puncak periodik pada spektrum frekuensi menengah-tinggi.
                   Layar (piksel grid) dan cetakan halftone cenderung
                   menghasilkan puncak tajam.
  * glare_ratio  : porsi piksel hampir jenuh (pantulan layar/kertas mengkilap).
  * sharpness    : variansi Laplacian; hasil rekam-ulang cenderung lebih halus.
  * identical_frame_ratio : pasangan frame berurutan yang piksel-pikselnya
                   identik (indikasi gambar statis yang disuntikkan berulang).

Semua ambang adalah nilai awal. Nilai mentah selalu dicatat di log pengujian
agar peneliti dapat mengkalibrasi dengan webcam/data uji masing-masing.
"""
from __future__ import annotations

from typing import Dict, List, Sequence, Tuple

import cv2
import numpy as np

import config
from face_detection import FaceBox, crop_with_margin

_FACE_SIZE = 128


def _ramp(x: float, lo: float, hi: float) -> float:
    if hi <= lo:
        return 0.0
    return float(np.clip((x - lo) / (hi - lo), 0.0, 1.0))


def _gray_face(crop_bgr: np.ndarray, size: int = _FACE_SIZE) -> np.ndarray:
    gray = cv2.cvtColor(crop_bgr, cv2.COLOR_BGR2GRAY)
    return cv2.resize(gray, (size, size), interpolation=cv2.INTER_AREA)


def sharpness(gray_face: np.ndarray) -> float:
    return float(cv2.Laplacian(gray_face, cv2.CV_64F).var())


def moire_peak_ratio(gray_face: np.ndarray) -> float:
    """Puncak spektrum terbesar pada pita frekuensi menengah-tinggi.

    Setiap bin dinormalisasi dengan median cincin radialnya (menghilangkan
    kemiringan 1/f spektrum citra alami) sehingga hanya puncak sempit
    (pola periodik) yang menghasilkan nilai besar.
    """
    size = gray_face.shape[0]
    g = gray_face.astype(np.float32)
    g -= g.mean()
    window = np.outer(np.hanning(size), np.hanning(size)).astype(np.float32)
    spec = np.abs(np.fft.fftshift(np.fft.fft2(g * window)))

    yy, xx = np.indices(spec.shape)
    radius = np.hypot(yy - size // 2, xx - size // 2)
    ring = radius.astype(np.int32)

    lo, hi = int(size * 0.25), int(size * 0.5)
    peak = 0.0
    for r in range(lo, hi):
        mask = ring == r
        vals = spec[mask]
        if vals.size < 8:
            continue
        med = float(np.median(vals)) + 1e-6
        peak = max(peak, float(vals.max()) / med)
    return peak


def glare_ratio(crop_bgr: np.ndarray) -> float:
    hsv = cv2.cvtColor(crop_bgr, cv2.COLOR_BGR2HSV)
    v, s = hsv[..., 2], hsv[..., 1]
    return float(np.mean((v >= 245) & (s < 60)))


def frame_mad(a_bgr: np.ndarray, b_bgr: np.ndarray) -> float:
    """Mean absolute difference dua frame (diperkecil dulu agar cepat)."""
    a = cv2.resize(cv2.cvtColor(a_bgr, cv2.COLOR_BGR2GRAY), (96, 72), interpolation=cv2.INTER_AREA)
    b = cv2.resize(cv2.cvtColor(b_bgr, cv2.COLOR_BGR2GRAY), (96, 72), interpolation=cv2.INTER_AREA)
    return float(np.mean(np.abs(a.astype(np.float32) - b.astype(np.float32))))


def identical_frame_ratio(images: Sequence[np.ndarray]) -> float:
    if len(images) < 2:
        return 0.0
    same = sum(1 for i in range(1, len(images)) if frame_mad(images[i - 1], images[i]) < config.IDENTICAL_FRAME_MAD)
    return same / (len(images) - 1)


def analyze_texture(samples: Sequence[Tuple[np.ndarray, FaceBox]]) -> Dict[str, object]:
    """Hitung sinyal tekstur untuk beberapa (gambar, kotak-wajah)."""
    moire: List[float] = []
    glare: List[float] = []
    sharp: List[float] = []
    for img, box in samples:
        crop = crop_with_margin(img, box, margin=0.10)
        if crop.size == 0 or min(crop.shape[:2]) < 32:
            continue
        gray = _gray_face(crop)
        moire.append(moire_peak_ratio(gray))
        glare.append(glare_ratio(crop))
        sharp.append(sharpness(gray))

    if not moire:
        return {"samples": 0, "score": 0.0, "moire_ratio": None, "glare_ratio": None, "sharpness": None, "parts": {}}

    m, g, s = float(np.median(moire)), float(np.median(glare)), float(np.median(sharp))
    parts = {
        "moire": _ramp(m, config.MOIRE_RATIO_LOW, config.MOIRE_RATIO_HIGH),
        "glare": _ramp(g, config.GLARE_RATIO_LOW, config.GLARE_RATIO_HIGH),
        "blur": 1.0 - _ramp(s, config.SHARPNESS_BAD, config.SHARPNESS_GOOD),
    }
    weights = config.TEXTURE_WEIGHTS
    score = sum(parts[k] * weights[k] for k in parts) / sum(weights.values())
    return {
        "samples": len(moire),
        "moire_ratio": round(m, 3),
        "glare_ratio": round(g, 4),
        "sharpness": round(s, 2),
        "parts": {k: round(v, 3) for k, v in parts.items()},
        "score": round(float(score), 3),
    }
