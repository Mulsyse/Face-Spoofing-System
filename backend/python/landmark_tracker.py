"""Pembungkus MediaPipe FaceMesh (hanya dipakai Version 2).

Dibuat lazy: server tetap bisa berjalan untuk Version 1 meskipun MediaPipe
belum terpasang. Jika V2 dipanggil tanpa MediaPipe, dikembalikan error 503
dengan petunjuk yang jelas.
"""
from __future__ import annotations

import threading
from dataclasses import dataclass
from typing import Optional

import cv2
import numpy as np

from errors import LivenessUnavailable


@dataclass
class TrackResult:
    n_faces: int
    landmarks: Optional[np.ndarray]  # (468, 2) dalam piksel; hanya jika n_faces == 1


class LandmarkTracker:
    def __init__(self) -> None:
        self._mesh = None
        self._lock = threading.Lock()

    def _ensure(self):
        if self._mesh is not None:
            return self._mesh
        try:
            import mediapipe as mp
            face_mesh = mp.solutions.face_mesh
        except Exception as exc:  # ImportError / AttributeError (mediapipe versi baru)
            raise LivenessUnavailable(
                "MediaPipe FaceMesh tidak tersedia. Pasang: pip install mediapipe==0.10.14 "
                "(gunakan Python 3.10/3.11)."
            ) from exc
        self._mesh = face_mesh.FaceMesh(
            static_image_mode=True,
            max_num_faces=2,
            refine_landmarks=False,
            min_detection_confidence=0.5,
        )
        return self._mesh

    def process(self, img_bgr: np.ndarray) -> TrackResult:
        mesh = self._ensure()
        rgb = cv2.cvtColor(img_bgr, cv2.COLOR_BGR2RGB)
        with self._lock:
            result = mesh.process(rgb)
        faces = result.multi_face_landmarks or []
        if len(faces) != 1:
            return TrackResult(n_faces=len(faces), landmarks=None)
        h, w = img_bgr.shape[:2]
        pts = np.array([[lm.x * w, lm.y * h] for lm in faces[0].landmark], dtype=np.float32)
        return TrackResult(n_faces=1, landmarks=pts)
