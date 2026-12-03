"""Pengenalan wajah (embedding + pencocokan).

MODUL INI DIPAKAI SAMA PERSIS OLEH VERSION 1 DAN VERSION 2 supaya perbandingan
adil: model, detektor, metrik jarak, dan threshold identik.
"""
from __future__ import annotations

import threading
from typing import Dict, List, Sequence

import numpy as np

import config
from errors import FaceNotFound, ServiceError
from face_detection import FaceBox, box_from_facial_area, select_single_face


class FaceRecognizer:
    def __init__(self) -> None:
        self.lock = threading.Lock()  # TensorFlow/Keras tidak aman dipakai paralel
        self._deepface = None

    # ------------------------------------------------------------------ utils
    def _df(self):
        if self._deepface is None:
            try:
                from deepface import DeepFace  # impor lambat -> lazy
            except ImportError as exc:  # pragma: no cover
                raise ServiceError(
                    "deepface_missing",
                    "Library DeepFace belum terpasang di server Python.",
                    status=503,
                    technical=True,
                ) from exc
            self._deepface = DeepFace
        return self._deepface

    def warmup(self) -> None:
        """Muat model sekali saat start agar permintaan pertama tidak lambat."""
        dummy = np.zeros((160, 160, 3), dtype=np.uint8)
        try:
            with self.lock:
                self._df().represent(
                    img_path=dummy,
                    model_name=config.MODEL_NAME,
                    detector_backend="skip",
                    enforce_detection=False,
                )
        except Exception:  # noqa: BLE001 - warmup hanya optimasi
            pass

    # -------------------------------------------------------------- embedding
    def embed(self, img_bgr: np.ndarray, *, strict_single: bool = True) -> Dict[str, object]:
        """Deteksi wajah lalu hitung embedding.

        Return: {"embedding": np.ndarray float32 ter-normalisasi L2, "box": FaceBox}
        """
        df = self._df()
        try:
            with self.lock:
                faces = df.represent(
                    img_path=img_bgr,
                    model_name=config.MODEL_NAME,
                    detector_backend=config.DETECTOR_BACKEND,
                    enforce_detection=True,
                    align=True,
                )
        except ValueError:
            # DeepFace melempar ValueError jika tidak ada wajah terdeteksi
            raise FaceNotFound() from None

        face = select_single_face(faces, strict_single=strict_single)
        vec = np.asarray(face["embedding"], dtype=np.float32)
        norm = float(np.linalg.norm(vec))
        if norm < 1e-9 or not np.isfinite(norm):
            raise FaceNotFound("Embedding wajah tidak valid.")
        return {"embedding": vec / norm, "box": box_from_facial_area(face["facial_area"])}

    # ------------------------------------------------------------- pencocokan
    @staticmethod
    def cosine_distance(a: np.ndarray, b: np.ndarray) -> float:
        a = np.asarray(a, dtype=np.float64)
        b = np.asarray(b, dtype=np.float64)
        denom = float(np.linalg.norm(a) * np.linalg.norm(b))
        if denom < 1e-12:
            return 1.0
        return float(1.0 - np.dot(a, b) / denom)

    def compare(self, probes: Sequence[np.ndarray], templates: Sequence[np.ndarray]) -> Dict[str, object]:
        """Bandingkan satu/beberapa probe dengan template yang tersimpan.

        Jarak per-probe = jarak minimum ke seluruh template. Jarak akhir = median
        antar-probe (untuk satu probe sama dengan jarak probe itu sendiri).
        """
        if not probes or not templates:
            raise ServiceError("no_template", "Template wajah tidak tersedia.", status=400, technical=True)
        per_probe: List[float] = []
        for p in probes:
            per_probe.append(min(self.cosine_distance(p, t) for t in templates))
        distance = float(np.median(per_probe))
        return {
            "distance": distance,
            "threshold": config.COSINE_THRESHOLD,
            "match": distance <= config.COSINE_THRESHOLD,
            "probes": len(per_probe),
        }
