"""Exception khusus layanan wajah.

`technical=True` berarti kegagalan bukan hasil keputusan keamanan (mis. wajah
tidak terdeteksi). PHP memakai flag ini agar percobaan tersebut tidak mencemari
statistik pengujian.
"""
from __future__ import annotations


class ServiceError(Exception):
    def __init__(self, code: str, message: str, *, status: int = 422, technical: bool = True):
        super().__init__(message)
        self.code = code
        self.message = message
        self.status = status
        self.technical = technical


class ImageError(ServiceError):
    def __init__(self, message: str, code: str = "image_invalid"):
        super().__init__(code, message, status=400, technical=True)


class FaceNotFound(ServiceError):
    def __init__(self, message: str = "Wajah tidak terdeteksi. Hadap kamera dengan pencahayaan cukup."):
        super().__init__("no_face", message, technical=True)


class FaceTooSmall(ServiceError):
    def __init__(self):
        super().__init__("face_too_small", "Wajah terlalu kecil/jauh. Dekatkan wajah ke kamera.", technical=True)


class MultipleFaces(ServiceError):
    def __init__(self):
        super().__init__("multiple_faces", "Terdeteksi lebih dari satu wajah. Pastikan hanya satu orang di depan kamera.", technical=True)


class LivenessUnavailable(ServiceError):
    def __init__(self, message: str):
        super().__init__("liveness_unavailable", message, status=503, technical=True)
