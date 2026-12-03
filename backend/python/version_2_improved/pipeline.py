"""VERSION 2 – IMPROVED FACE RECOGNITION (dengan Liveness Detection).

Alur: landmark per frame -> liveness (challenge acak + anti-spoof)
      -> JIKA lolos -> embedding frame frontal -> cocokkan (modul SAMA dengan V1).

Pencocokan identitas hanya dijalankan setelah liveness berhasil.
Sistem ini mempersulit foto cetak, foto di layar, dan video yang tidak
sinkron dengan perintah acak, tetapi TIDAK kebal terhadap semua serangan
(deepfake real-time, video yang direspons manual, injeksi kamera virtual, dll).
"""
from __future__ import annotations

from typing import Any, Dict, List, Sequence, Tuple

import numpy as np

import config
from errors import FaceNotFound, ServiceError
from face_recognizer import FaceRecognizer
from landmark_tracker import LandmarkTracker
from liveness_detection import FrameObs, LivenessReport, evaluate_liveness

_FAIL_MESSAGES = {
    "challenge_failed": "Verifikasi keaktifan gagal: gerakan tidak sesuai instruksi.",
    "static_frames": "Verifikasi keaktifan gagal: input terdeteksi statis.",
    "texture_spoof": "Verifikasi keaktifan gagal: indikasi foto/layar terdeteksi.",
    "antispoof_model": "Verifikasi keaktifan gagal: model anti-spoofing menandai input sebagai palsu.",
    "face_not_visible": "Wajah tidak terlihat jelas selama pemindaian. Ulangi dengan pencahayaan cukup.",
    "multiple_faces": "Terdeteksi lebih dari satu wajah. Pastikan hanya Anda di depan kamera.",
    "eyes_not_visible": "Mata tidak terdeteksi dengan jelas. Lepas penghalang/kacamata gelap dan ulangi.",
}


def _deepface_antispoof(recognizer: FaceRecognizer, frames: Sequence[np.ndarray]) -> Dict[str, Any]:
    """Lapisan opsional: model MiniFASNet bawaan DeepFace (butuh PyTorch)."""
    try:
        from deepface import DeepFace
    except ImportError:
        return {"spoof": False, "summary": {"enabled": False, "error": "deepface tidak terpasang"}}

    real = fake = 0
    scores: List[float] = []
    try:
        for img in frames:
            try:
                with recognizer.lock:
                    objs = DeepFace.extract_faces(
                        img_path=img,
                        detector_backend=config.DETECTOR_BACKEND,
                        enforce_detection=True,
                        anti_spoofing=True,
                    )
            except ValueError:
                continue
            if not objs:
                continue
            obj = objs[0]
            if obj.get("is_real") is True:
                real += 1
            elif obj.get("is_real") is False:
                fake += 1
            score = obj.get("antispoof_score", obj.get("antispoofing_score"))
            if isinstance(score, (int, float)):
                scores.append(float(score))
    except (ImportError, ModuleNotFoundError) as exc:  # torch belum terpasang
        return {"spoof": False, "summary": {"enabled": False, "error": f"dependensi anti-spoofing: {exc}"}}

    summary = {
        "enabled": True,
        "real_votes": real,
        "fake_votes": fake,
        "mean_score": round(float(np.mean(scores)), 3) if scores else None,
    }
    return {"spoof": fake > real, "summary": summary}


def _observe(tracker: LandmarkTracker, frames: Sequence[Tuple[int, np.ndarray]]) -> List[FrameObs]:
    observations: List[FrameObs] = []
    for step, img in frames:
        tracked = tracker.process(img)
        observations.append(FrameObs(step=step, n_faces=tracked.n_faces, landmarks=tracked.landmarks, image=img))
    return observations


def authenticate(
    recognizer: FaceRecognizer,
    tracker: LandmarkTracker,
    steps: Sequence[str],
    frames: Sequence[Tuple[int, np.ndarray]],
    templates: Sequence[np.ndarray],
) -> Dict[str, Any]:
    observations = _observe(tracker, frames)
    report: LivenessReport = evaluate_liveness(observations, steps)

    if report.passed and config.USE_DEEPFACE_ANTISPOOF:
        verdict = _deepface_antispoof(
            recognizer, [observations[i].image for i in report.selected_frontal if observations[i].image is not None]
        )
        report.signals["deepface_antispoof"] = verdict["summary"]
        if verdict["spoof"]:
            report.mark_spoof("antispoof_model")

    liveness = report.to_dict()

    if not report.passed:
        return {
            "authenticated": False,
            "technical": report.technical,
            "message": _FAIL_MESSAGES.get(report.failure_code or "", "Verifikasi keaktifan gagal."),
            "liveness": liveness,
            "recognition": {"performed": False, "match": None, "distance": None,
                            "threshold": config.COSINE_THRESHOLD, "frames_used": 0},
        }

    # --- Liveness lolos -> baru cocokkan identitas -------------------------
    probes: List[np.ndarray] = []
    for idx in report.selected_frontal:
        img = observations[idx].image
        if img is None:
            continue
        try:
            probes.append(recognizer.embed(img)["embedding"])
        except ServiceError:
            continue  # frame ini gagal dideteksi detektor DeepFace; coba frame lain
    if not probes:
        raise FaceNotFound("Wajah tidak terbaca untuk pencocokan identitas. Ulangi pemindaian.")

    match = recognizer.compare(probes, templates)
    ok = bool(match["match"])
    return {
        "authenticated": ok,
        "technical": False,
        "message": "Liveness lolos dan wajah cocok." if ok else "Liveness lolos tetapi wajah tidak cocok.",
        "liveness": liveness,
        "recognition": {
            "performed": True,
            "match": ok,
            "distance": round(float(match["distance"]), 6),
            "threshold": match["threshold"],
            "frames_used": match["probes"],
        },
    }
