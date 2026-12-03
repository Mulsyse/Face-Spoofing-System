"""VERSION 1 – VULNERABLE FACE RECOGNITION (simulasi, untuk penelitian).

Alur: deteksi wajah -> embedding -> cocokkan dengan template -> keputusan.

SENGAJA TIDAK ADA:
  * Liveness Detection (kedip, toleh, challenge-response)
  * Anti-spoofing berbasis tekstur / model
  * Pemeriksaan apakah input berasal dari wajah hidup atau media statis

Akibatnya foto cetak, foto di layar HP, atau foto di monitor yang cukup mirip
(jarak <= threshold) akan DITERIMA. Kerentanan ini hanya ada pada mekanisme
autentikasi wajah; bagian aplikasi lain (database, session) tetap aman.
"""
from __future__ import annotations

from typing import Dict, Sequence

import numpy as np

from face_recognizer import FaceRecognizer


def authenticate(recognizer: FaceRecognizer, image_bgr: np.ndarray, templates: Sequence[np.ndarray]) -> Dict[str, object]:
    face = recognizer.embed(image_bgr)  # FaceNotFound / FaceTooSmall / MultipleFaces -> ServiceError
    result = recognizer.compare([face["embedding"]], templates)
    match = bool(result["match"])
    return {
        "authenticated": match,
        "technical": False,
        "message": "Wajah cocok." if match else "Wajah tidak cocok.",
        "liveness": {"checked": False, "passed": None, "spoofing_detected": False},
        "recognition": {
            "performed": True,
            "match": match,
            "distance": round(float(result["distance"]), 6),
            "threshold": result["threshold"],
            "frames_used": 1,
        },
    }
