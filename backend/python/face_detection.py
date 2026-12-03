"""Deteksi wajah & pemeriksaan kualitas dasar.

Pemeriksaan di sini BUKAN anti-spoofing. Hanya memastikan ada tepat satu wajah
yang cukup besar untuk diproses. Dipakai sama oleh Version 1 dan Version 2.
"""
from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Dict, List

import numpy as np

import config
from errors import FaceNotFound, FaceTooSmall, MultipleFaces


@dataclass(frozen=True)
class FaceBox:
    x: int
    y: int
    w: int
    h: int

    @property
    def area(self) -> int:
        return self.w * self.h


def box_from_facial_area(area: Dict[str, Any]) -> FaceBox:
    return FaceBox(int(area.get("x", 0)), int(area.get("y", 0)), int(area.get("w", 0)), int(area.get("h", 0)))


def select_single_face(faces: List[Dict[str, Any]], *, strict_single: bool = True) -> Dict[str, Any]:
    """Pilih satu wajah dari hasil DeepFace.represent().

    - Tidak ada wajah  -> FaceNotFound
    - Banyak wajah     -> MultipleFaces (jika strict_single) atau ambil yang terbesar
    - Terlalu kecil    -> FaceTooSmall
    """
    valid = [f for f in faces if f.get("facial_area") and box_from_facial_area(f["facial_area"]).area > 0]
    if not valid:
        raise FaceNotFound()
    valid.sort(key=lambda f: box_from_facial_area(f["facial_area"]).area, reverse=True)

    if len(valid) > 1 and strict_single:
        first = box_from_facial_area(valid[0]["facial_area"]).area
        second = box_from_facial_area(valid[1]["facial_area"]).area
        # abaikan deteksi palsu yang jauh lebih kecil dari wajah utama
        if second > 0.35 * first:
            raise MultipleFaces()

    best = valid[0]
    box = box_from_facial_area(best["facial_area"])
    if min(box.w, box.h) < config.MIN_FACE_PX:
        raise FaceTooSmall()
    return best


def crop_with_margin(img: np.ndarray, box: FaceBox, margin: float = 0.15) -> np.ndarray:
    h, w = img.shape[:2]
    mx, my = int(box.w * margin), int(box.h * margin)
    x0, y0 = max(0, box.x - mx), max(0, box.y - my)
    x1, y1 = min(w, box.x + box.w + mx), min(h, box.y + box.h + my)
    return img[y0:y1, x0:x1]
