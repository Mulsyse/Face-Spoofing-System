"""Liveness Detection (HANYA dipakai Version 2).

Pendekatan: *active liveness* (challenge-response) + pemeriksaan sinyal citra.

1. Challenge acak dari server: urutan aksi {blink, turn_left, turn_right}.
   Frame dikirim per-jendela waktu (step). Foto/video yang tidak sinkron
   dengan perintah acak tidak akan lolos.
2. Kedip      : Eye Aspect Ratio (EAR) dari landmark MediaPipe FaceMesh.
3. Toleh      : estimasi yaw dari posisi ujung hidung relatif terhadap tepi wajah.
4. Frame statis: deteksi frame identik (gambar yang disuntikkan berulang).
5. Tekstur    : moire / glare / blur (lihat texture_analysis.py).

KETERBATASAN (jujur): metode ini TIDAK kebal terhadap semua serangan. Lihat
docs/PENJELASAN.md bagian "Keterbatasan".

Orientasi: frame dikirim browser TANPA cermin. Pengguna menoleh ke KIRI-nya =
hidung bergeser ke KANAN pada gambar mentah => yaw positif = toleh kiri.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, Dict, List, Optional, Sequence

import numpy as np

import config
import texture_analysis as tex
from face_detection import FaceBox

# Indeks landmark MediaPipe FaceMesh (468 titik)
RIGHT_EYE = (33, 160, 158, 133, 153, 144)   # p1..p6 (mata kanan subjek)
LEFT_EYE = (362, 385, 387, 263, 373, 380)   # p1..p6 (mata kiri subjek)
NOSE_TIP = 1
FACE_EDGE_A = 234
FACE_EDGE_B = 454

ACTIONS = ("blink", "turn_left", "turn_right")
NEUTRAL_STEP = -1
TECHNICAL_CODES = {"face_not_visible", "multiple_faces", "eyes_not_visible"}


# ----------------------------------------------------------------- geometri
def eye_aspect_ratio(pts6: np.ndarray) -> float:
    p1, p2, p3, p4, p5, p6 = (np.asarray(p, dtype=np.float64) for p in pts6)
    horizontal = 2.0 * np.linalg.norm(p1 - p4)
    if horizontal < 1e-6:
        return 0.0
    return float((np.linalg.norm(p2 - p6) + np.linalg.norm(p3 - p5)) / horizontal)


def mean_ear(landmarks: np.ndarray) -> float:
    left = eye_aspect_ratio(landmarks[list(LEFT_EYE)])
    right = eye_aspect_ratio(landmarks[list(RIGHT_EYE)])
    return (left + right) / 2.0


def yaw_degrees(landmarks: np.ndarray) -> float:
    """Estimasi yaw kasar (derajat). Positif = pengguna menoleh ke KIRI-nya."""
    xa, xb = float(landmarks[FACE_EDGE_A][0]), float(landmarks[FACE_EDGE_B][0])
    lo, hi = min(xa, xb), max(xa, xb)
    width = hi - lo
    if width < 1e-6:
        return 0.0
    ratio = (float(landmarks[NOSE_TIP][0]) - lo) / width
    s = float(np.clip((ratio - 0.5) * 2.0, -1.0, 1.0))
    return float(np.degrees(np.arcsin(s)))


def landmarks_bbox(landmarks: np.ndarray, img_shape: Sequence[int]) -> FaceBox:
    h, w = img_shape[:2]
    x0, y0 = np.min(landmarks, axis=0)
    x1, y1 = np.max(landmarks, axis=0)
    x0, y0 = max(0, int(x0)), max(0, int(y0))
    x1, y1 = min(w, int(x1)), min(h, int(y1))
    return FaceBox(x0, y0, max(0, x1 - x0), max(0, y1 - y0))


# ------------------------------------------------------------------ observasi
@dataclass
class FrameObs:
    step: int                              # -1 = fase netral, 0.. = indeks aksi
    n_faces: int
    landmarks: Optional[np.ndarray] = None  # (468, 2) piksel, jika tepat 1 wajah
    image: Optional[np.ndarray] = None      # BGR (untuk analisis tekstur)
    ear: Optional[float] = field(default=None, init=False)
    yaw: Optional[float] = field(default=None, init=False)

    def __post_init__(self) -> None:
        if self.n_faces == 1 and self.landmarks is not None:
            self.ear = mean_ear(self.landmarks)
            self.yaw = yaw_degrees(self.landmarks)

    @property
    def valid(self) -> bool:
        return self.n_faces == 1 and self.landmarks is not None


# ------------------------------------------------------------- evaluasi aksi
def evaluate_blink(ears: Sequence[Optional[float]], baseline_ear: float) -> Dict[str, Any]:
    """Kedip valid: EAR turun di bawah ambang lalu pulih (ada frame terbuka
    sebelum dan sesudah). Satu frame saja harus turun lebih dalam agar noise
    landmark tidak dianggap kedip."""
    thr = min(config.EAR_ABS_THRESHOLD, baseline_ear * config.EAR_REL_THRESHOLD)
    deep = baseline_ear * 0.60
    vals = list(ears)
    closed = [e is not None and e < thr for e in vals]
    is_open = [e is not None and e >= thr for e in vals]

    runs: List[tuple] = []
    i = 0
    while i < len(vals):
        if closed[i]:
            j = i
            while j + 1 < len(vals) and closed[j + 1]:
                j += 1
            runs.append((i, j))
            i = j + 1
        else:
            i += 1

    passed = False
    for a, b in runs:
        length = b - a + 1
        if length > config.BLINK_MAX_RUN_FRAMES:
            continue  # mata terpejam lama, bukan kedip
        depth_ok = length >= 2 or (vals[a] is not None and vals[a] < deep)
        if depth_ok and any(is_open[:a]) and any(is_open[b + 1:]):
            passed = True
            break

    valid = [e for e in vals if e is not None]
    return {
        "action": "blink",
        "passed": passed,
        "threshold": round(float(thr), 4),
        "min_ear": round(float(min(valid)), 4) if valid else None,
        "closed_runs": len(runs),
        "frames": len(vals),
    }


def evaluate_turn(rel_yaws: Sequence[Optional[float]], action: str) -> Dict[str, Any]:
    sign = 1.0 if action == "turn_left" else -1.0
    vals = [sign * y for y in rel_yaws if y is not None]
    reached = [v for v in vals if v >= config.TURN_MIN_DEG]
    return {
        "action": action,
        "passed": len(reached) >= config.TURN_MIN_FRAMES,
        "peak_deg": round(float(max(vals)), 1) if vals else None,
        "required_deg": config.TURN_MIN_DEG,
        "frames": len(rel_yaws),
    }


# ----------------------------------------------------------------- laporan
@dataclass
class LivenessReport:
    passed: bool
    failure_code: Optional[str]
    technical: bool
    presence_ratio: float
    steps: List[Dict[str, Any]]
    signals: Dict[str, Any]
    selected_frontal: List[int] = field(default_factory=list)  # indeks pada daftar observasi

    @property
    def spoofing_detected(self) -> bool:
        return (not self.passed) and (not self.technical)

    def mark_spoof(self, code: str) -> None:
        self.passed = False
        self.technical = False
        self.failure_code = code

    def to_dict(self) -> Dict[str, Any]:
        return {
            "checked": True,
            "passed": self.passed,
            "spoofing_detected": self.spoofing_detected,
            "technical": self.technical,
            "failure_code": self.failure_code,
            "presence_ratio": round(self.presence_ratio, 3),
            "steps": self.steps,
            "signals": self.signals,
        }


def _failed_report(code: str, presence: float, steps: Sequence[str], signals: Dict[str, Any]) -> LivenessReport:
    return LivenessReport(
        passed=False,
        failure_code=code,
        technical=code in TECHNICAL_CODES,
        presence_ratio=presence,
        steps=[{"action": a, "passed": False, "detail": "tidak dievaluasi"} for a in steps],
        signals=signals,
    )


def select_frontal_frames(obs: Sequence[FrameObs], baseline_yaw: float, baseline_ear: float, n: int) -> List[int]:
    """Pilih frame menghadap depan, mata terbuka, paling tajam (untuk pencocokan)."""
    candidates = []
    for idx, o in enumerate(obs):
        if not o.valid or o.image is None:
            continue
        if abs((o.yaw or 0.0) - baseline_yaw) > config.FRONTAL_MAX_DEG:
            continue
        if (o.ear or 0.0) < 0.85 * baseline_ear:
            continue
        box = landmarks_bbox(o.landmarks, o.image.shape)  # type: ignore[arg-type]
        if min(box.w, box.h) < config.MIN_FACE_PX:
            continue
        sharp = tex.sharpness(tex._gray_face(o.image[box.y:box.y + box.h, box.x:box.x + box.w]))  # noqa: SLF001
        candidates.append((sharp, idx))
    candidates.sort(reverse=True)
    return [idx for _, idx in candidates[:n]]


def evaluate_liveness(obs: Sequence[FrameObs], steps: Sequence[str]) -> LivenessReport:
    total = len(obs)
    valid = [o for o in obs if o.valid]
    multi = sum(1 for o in obs if o.n_faces > 1)
    presence = len(valid) / total if total else 0.0
    signals: Dict[str, Any] = {"frames_total": total, "frames_valid": len(valid)}

    if total and multi / total > config.MULTI_FACE_MAX_RATIO:
        return _failed_report("multiple_faces", presence, steps, signals)
    if presence < config.FACE_PRESENCE_MIN_RATIO:
        return _failed_report("face_not_visible", presence, steps, signals)

    ears = [o.ear for o in valid if o.ear is not None]
    baseline_ear = float(np.percentile(ears, 80))
    signals["baseline_ear"] = round(baseline_ear, 4)
    if baseline_ear < config.EAR_MIN_BASELINE:
        return _failed_report("eyes_not_visible", presence, steps, signals)

    neutral = [o.yaw for o in valid if o.step == NEUTRAL_STEP and o.yaw is not None]
    pool = neutral if len(neutral) >= 3 else [o.yaw for o in valid if o.yaw is not None]
    baseline_yaw = float(np.median(pool))
    signals["baseline_yaw_deg"] = round(baseline_yaw, 1)

    # --- challenge per langkah --------------------------------------------
    step_results: List[Dict[str, Any]] = []
    for idx, action in enumerate(steps):
        window = [o for o in obs if o.step == idx]
        if len(window) < 6:
            step_results.append({"action": action, "passed": False, "detail": "frame terlalu sedikit"})
            continue
        if action == "blink":
            res = evaluate_blink([o.ear for o in window], baseline_ear)
        elif action in ("turn_left", "turn_right"):
            res = evaluate_turn([None if o.yaw is None else o.yaw - baseline_yaw for o in window], action)
        else:  # tidak mungkin terjadi: PHP hanya mengirim aksi dari daftar putih
            res = {"action": action, "passed": False, "detail": "aksi tidak dikenal"}
        step_results.append(res)
    challenge_ok = all(r["passed"] for r in step_results) and len(step_results) == len(steps)

    # --- frame statis -------------------------------------------------------
    images = [o.image for o in valid if o.image is not None]
    identical = tex.identical_frame_ratio(images)
    signals["identical_frame_ratio"] = round(identical, 3)
    static = identical > config.IDENTICAL_FRAME_RATIO_MAX

    # --- tekstur ------------------------------------------------------------
    texture: Dict[str, Any] = {"samples": 0, "score": 0.0}
    frontal = [
        (i, o) for i, o in enumerate(obs)
        if o.valid and o.image is not None and abs((o.yaw or 0.0) - baseline_yaw) <= config.FRONTAL_MAX_DEG * 1.5
    ]
    if frontal:
        picks = np.linspace(0, len(frontal) - 1, num=min(config.TEXTURE_SAMPLE_FRAMES, len(frontal))).astype(int)
        samples = []
        for p in picks:
            _, o = frontal[int(p)]
            samples.append((o.image, landmarks_bbox(o.landmarks, o.image.shape)))  # type: ignore[arg-type]
        texture = tex.analyze_texture(samples)
    signals["texture"] = texture
    texture_spoof = float(texture.get("score", 0.0)) >= config.SPOOF_SCORE_THRESHOLD

    code: Optional[str] = None
    if static:
        code = "static_frames"
    elif not challenge_ok:
        code = "challenge_failed"
    elif texture_spoof:
        code = "texture_spoof"

    frontal_idx = select_frontal_frames(obs, baseline_yaw, baseline_ear, config.V2_MATCH_FRAMES)
    return LivenessReport(
        passed=code is None,
        failure_code=code,
        technical=False,
        presence_ratio=presence,
        steps=step_results,
        signals=signals,
        selected_frontal=frontal_idx,
    )
