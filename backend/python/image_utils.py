"""Dekode & validasi gambar yang diterima dari PHP (base64 JPEG/PNG)."""
from __future__ import annotations

import base64
import binascii

import cv2
import numpy as np

import config
from errors import ImageError


def decode_b64_image(data: object) -> np.ndarray:
    """Dekode string base64 (boleh berawalan data-URL) menjadi array BGR.

    Memvalidasi tipe, ukuran byte, dan dimensi. Tidak pernah menulis ke disk.
    """
    if not isinstance(data, str) or not data:
        raise ImageError("Gambar tidak valid.")
    if "base64," in data[:64]:
        data = data.split("base64,", 1)[1]
    if len(data) > int(config.MAX_IMAGE_BYTES * 1.4):
        raise ImageError("Ukuran gambar terlalu besar.")
    try:
        raw = base64.b64decode(data, validate=True)
    except (binascii.Error, ValueError):
        raise ImageError("Format base64 gambar tidak valid.") from None
    if len(raw) > config.MAX_IMAGE_BYTES:
        raise ImageError("Ukuran gambar terlalu besar.")

    buf = np.frombuffer(raw, dtype=np.uint8)
    img = cv2.imdecode(buf, cv2.IMREAD_COLOR)
    if img is None:
        raise ImageError("Gambar tidak dapat dibaca (harus JPEG/PNG).")
    h, w = img.shape[:2]
    if min(h, w) < config.MIN_IMAGE_SIDE or max(h, w) > config.MAX_IMAGE_SIDE:
        raise ImageError("Dimensi gambar di luar batas yang diizinkan.")
    return img
