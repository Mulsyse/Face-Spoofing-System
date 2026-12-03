"""Membuat backend/.env dari backend/.env.example dengan kunci rahasia acak.

Pemakaian (dari folder proyek):
    python backend/generate_env.py
    python backend/generate_env.py --force      # timpa .env yang sudah ada
"""
from __future__ import annotations

import base64
import secrets
import sys
from pathlib import Path

BACKEND = Path(__file__).resolve().parent
EXAMPLE = BACKEND / ".env.example"
TARGET = BACKEND / ".env"


def main() -> int:
    force = "--force" in sys.argv
    if TARGET.exists() and not force:
        print(f"[!] {TARGET} sudah ada. Gunakan --force untuk menimpa.")
        return 1
    if not EXAMPLE.exists():
        print(f"[!] {EXAMPLE} tidak ditemukan.")
        return 1

    api_key = secrets.token_hex(32)
    data_key = base64.b64encode(secrets.token_bytes(32)).decode("ascii")

    out = []
    for line in EXAMPLE.read_text(encoding="utf-8").splitlines():
        if line.startswith("FACE_API_KEY="):
            line = f"FACE_API_KEY={api_key}"
        elif line.startswith("FACE_DATA_KEY="):
            line = f"FACE_DATA_KEY={data_key}"
        out.append(line)
    TARGET.write_text("\n".join(out) + "\n", encoding="utf-8")
    print(f"[ok] {TARGET} dibuat dengan kunci acak baru.")
    print("     Simpan cadangan FACE_DATA_KEY: tanpa kunci ini template wajah")
    print("     yang sudah tersimpan di database tidak bisa didekripsi lagi.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
