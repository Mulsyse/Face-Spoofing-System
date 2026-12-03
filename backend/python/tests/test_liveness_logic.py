"""Uji logika liveness TANPA TensorFlow/DeepFace/MediaPipe/kamera.

Landmark dibuat sintetis agar aturan keputusan (kedip, toleh, frame statis,
kegagalan teknis) dapat diverifikasi secara deterministik.

Jalankan:  python -m unittest discover -s tests -v
"""
from __future__ import annotations

import sys
import unittest
from pathlib import Path
from typing import List, Optional

import cv2
import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

import config  # noqa: E402
import liveness_detection as ld  # noqa: E402
import texture_analysis as tex  # noqa: E402
from liveness_detection import FrameObs, evaluate_liveness  # noqa: E402

OPEN_EAR = 0.30
CLOSED_EAR = 0.08
RATIO_20_DEG = 0.67   # (0.67-0.5)*2 = 0.34 -> asin ~ 19.9 deg


def make_landmarks(ear: float = OPEN_EAR, nose_ratio: float = 0.5) -> np.ndarray:
    lm = np.zeros((468, 2), dtype=np.float32)

    def set_eye(indices, cx):
        p1, p2, p3, p4, p5, p6 = indices
        half_w, h = 15.0, ear * 15.0 * 2 / 2 * 1.0  # EAR = 4h / (2*w) dengan w = 30
        h = ear * 30.0 / 2.0 / 1.0 * 0.5 * 2 / 2 * 2 / 2  # disederhanakan di bawah
        h = ear * 15.0  # 2h*2 /(2*30) = ear  -> h = ear*15
        lm[p1] = (cx - half_w, 100)
        lm[p4] = (cx + half_w, 100)
        lm[p2] = (cx - 5, 100 - h)
        lm[p6] = (cx - 5, 100 + h)
        lm[p3] = (cx + 5, 100 - h)
        lm[p5] = (cx + 5, 100 + h)

    set_eye(ld.RIGHT_EYE, 140)
    set_eye(ld.LEFT_EYE, 260)
    lm[ld.FACE_EDGE_A] = (100, 150)
    lm[ld.FACE_EDGE_B] = (300, 150)
    lm[ld.NOSE_TIP] = (100 + 200 * nose_ratio, 140)
    return lm


def obs(step: int, ear: float = OPEN_EAR, ratio: float = 0.5, image: Optional[np.ndarray] = None) -> FrameObs:
    return FrameObs(step=step, n_faces=1, landmarks=make_landmarks(ear, ratio), image=image)


def genuine_sequence(steps: List[str], neutral: int = 12, per_step: int = 24) -> List[FrameObs]:
    frames = [obs(-1) for _ in range(neutral)]
    for idx, action in enumerate(steps):
        for k in range(per_step):
            ear, ratio = OPEN_EAR, 0.5
            if action == "blink" and 10 <= k <= 12:
                ear = CLOSED_EAR
            if action == "turn_left" and 8 <= k <= 18:
                ratio = RATIO_20_DEG
            if action == "turn_right" and 8 <= k <= 18:
                ratio = 1.0 - RATIO_20_DEG
            frames.append(obs(idx, ear, ratio))
    return frames


class GeometryTests(unittest.TestCase):
    def test_ear_open_vs_closed(self):
        self.assertAlmostEqual(ld.mean_ear(make_landmarks(0.30)), 0.30, places=3)
        self.assertLess(ld.mean_ear(make_landmarks(0.08)), 0.10)

    def test_yaw_sign_and_magnitude(self):
        self.assertAlmostEqual(ld.yaw_degrees(make_landmarks(nose_ratio=0.5)), 0.0, places=3)
        left = ld.yaw_degrees(make_landmarks(nose_ratio=RATIO_20_DEG))
        right = ld.yaw_degrees(make_landmarks(nose_ratio=1 - RATIO_20_DEG))
        self.assertGreater(left, 15)      # positif = menoleh ke kiri pengguna
        self.assertLess(right, -15)
        self.assertAlmostEqual(left, -right, places=3)


class LivenessDecisionTests(unittest.TestCase):
    steps = ["blink", "turn_left", "turn_right"]

    def test_genuine_passes(self):
        report = evaluate_liveness(genuine_sequence(self.steps), self.steps)
        self.assertTrue(report.passed, report.to_dict())
        self.assertFalse(report.spoofing_detected)
        self.assertIsNone(report.failure_code)

    def test_other_random_orders_pass(self):
        for steps in (["turn_right", "blink", "turn_left"], ["turn_left", "turn_right", "blink"]):
            report = evaluate_liveness(genuine_sequence(steps), steps)
            self.assertTrue(report.passed, (steps, report.to_dict()))

    def test_static_photo_fails_challenge(self):
        # Foto: tidak pernah berkedip / menoleh
        frames = [obs(-1) for _ in range(12)] + [obs(i) for i in range(3) for _ in range(24)]
        report = evaluate_liveness(frames, self.steps)
        self.assertFalse(report.passed)
        self.assertEqual(report.failure_code, "challenge_failed")
        self.assertTrue(report.spoofing_detected)

    def test_wrong_direction_fails(self):
        wrong = ["blink", "turn_right", "turn_left"]
        report = evaluate_liveness(genuine_sequence(self.steps), wrong)  # gerakan = kiri, diminta = kanan
        self.assertFalse(report.passed)
        self.assertEqual(report.failure_code, "challenge_failed")

    def test_eyes_closed_whole_time_is_not_blink(self):
        frames = [obs(-1) for _ in range(12)]
        for k in range(24):  # mata terbuka lalu terpejam terus
            frames.append(obs(0, OPEN_EAR if k < 4 else CLOSED_EAR))
        report = evaluate_liveness(frames, ["blink"])
        self.assertFalse(report.passed)

    def test_single_shallow_dip_is_noise_but_deep_dip_is_blink(self):
        base = [OPEN_EAR] * 10
        shallow = base[:5] + [0.20] + base[5:]      # < ambang 0.22 tapi tidak dalam
        deep = base[:5] + [0.10] + base[5:]
        self.assertFalse(ld.evaluate_blink(shallow, OPEN_EAR)["passed"])
        self.assertTrue(ld.evaluate_blink(deep, OPEN_EAR)["passed"])
        two_frames = base[:5] + [0.20, 0.19] + base[5:]
        self.assertTrue(ld.evaluate_blink(two_frames, OPEN_EAR)["passed"])

    def test_face_missing_is_technical_not_spoof(self):
        frames = genuine_sequence(self.steps)
        for i in range(0, len(frames), 2):  # separuh frame tanpa wajah
            frames[i] = FrameObs(step=frames[i].step, n_faces=0)
        report = evaluate_liveness(frames, self.steps)
        self.assertFalse(report.passed)
        self.assertEqual(report.failure_code, "face_not_visible")
        self.assertTrue(report.technical)
        self.assertFalse(report.spoofing_detected)

    def test_multiple_faces_is_technical(self):
        frames = genuine_sequence(self.steps)
        for i in range(0, 30):
            frames[i] = FrameObs(step=frames[i].step, n_faces=2)
        report = evaluate_liveness(frames, self.steps)
        self.assertEqual(report.failure_code, "multiple_faces")
        self.assertTrue(report.technical)

    def test_step_with_too_few_frames_fails(self):
        frames = [f for f in genuine_sequence(self.steps) if not (f.step == 1 and True)]
        frames += [obs(1) for _ in range(3)]
        report = evaluate_liveness(frames, self.steps)
        self.assertFalse(report.passed)

    def test_identical_frames_flagged_static(self):
        rng = np.random.default_rng(0)
        still = rng.integers(0, 255, (300, 400, 3), dtype=np.uint8)
        frames = [obs(s.step, ratio=0.5, image=still.copy()) for s in genuine_sequence(self.steps)]
        # gerakan genuine tetap ada pada landmark, tetapi piksel identik => injeksi gambar statis
        genuine = genuine_sequence(self.steps)
        for f, g in zip(frames, genuine):
            f.landmarks = g.landmarks
            f.ear, f.yaw = g.ear, g.yaw
        report = evaluate_liveness(frames, self.steps)
        self.assertEqual(report.failure_code, "static_frames")
        self.assertTrue(report.spoofing_detected)

    def test_noisy_frames_not_flagged_static(self):
        rng = np.random.default_rng(1)
        frames = genuine_sequence(self.steps)
        for f in frames:
            f.image = rng.integers(0, 255, (300, 400, 3), dtype=np.uint8)
        report = evaluate_liveness(frames, self.steps)
        self.assertLess(report.signals["identical_frame_ratio"], 0.1)


class TextureTests(unittest.TestCase):
    @staticmethod
    def natural_like(seed: int = 0, size: int = 220) -> np.ndarray:
        """Citra mirip webcam: gradien halus + derau sensor + sedikit blur."""
        rng = np.random.default_rng(seed)
        yy, xx = np.mgrid[0:size, 0:size].astype(np.float32)
        base = 120 + 50 * np.sin(xx / 37.0) * np.cos(yy / 41.0)
        img = base + rng.normal(0, 6, (size, size))
        img = cv2.GaussianBlur(img.astype(np.float32), (0, 0), 1.2)
        return np.clip(np.stack([img] * 3, axis=-1), 0, 255).astype(np.uint8)

    def test_periodic_pattern_raises_moire_ratio(self):
        natural = self.natural_like()
        grid = natural.astype(np.float32).copy()
        xx = np.arange(grid.shape[1])[None, :, None]
        grid += 25 * np.sin(2 * np.pi * xx / 3.0)  # pola piksel layar (periode 3 px)
        grid = np.clip(grid, 0, 255).astype(np.uint8)

        g_nat = tex._gray_face(natural)   # noqa: SLF001
        g_grid = tex._gray_face(grid)     # noqa: SLF001
        r_nat = tex.moire_peak_ratio(g_nat)
        r_grid = tex.moire_peak_ratio(g_grid)
        print(f"\n  moire natural={r_nat:.2f} grid={r_grid:.2f} (LOW={config.MOIRE_RATIO_LOW}, HIGH={config.MOIRE_RATIO_HIGH})")
        self.assertGreater(r_grid, r_nat * 1.5)
        self.assertLess(r_nat, config.MOIRE_RATIO_LOW, "citra alami tidak boleh dicurigai")

    def test_glare_ratio(self):
        img = np.full((100, 100, 3), 120, dtype=np.uint8)
        img[:20, :] = 255
        self.assertAlmostEqual(tex.glare_ratio(img), 0.2, places=2)

    def test_sharpness_blur_lower(self):
        sharp = tex._gray_face(self.natural_like(2))  # noqa: SLF001
        blurred = cv2.GaussianBlur(sharp, (0, 0), 3)
        self.assertLess(tex.sharpness(blurred), tex.sharpness(sharp))

    def test_analyze_texture_natural_below_threshold(self):
        img = self.natural_like(3, 300)
        box = ld.FaceBox(40, 40, 220, 220)
        res = tex.analyze_texture([(img, box)] * 4)
        print(f"\n  texture natural: {res}")
        self.assertLess(res["score"], config.SPOOF_SCORE_THRESHOLD)


if __name__ == "__main__":
    unittest.main(verbosity=2)
