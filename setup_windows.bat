@echo off
REM Menyiapkan lingkungan Python (venv + library) dan file konfigurasi .env.
REM Jalankan dari folder proyek:  setup_windows.bat
REM Butuh Python 3.10 atau 3.11 (64-bit) yang sudah masuk PATH.

cd /d "%~dp0"
python --version || (echo Python tidak ditemukan. Pasang Python 3.10/3.11 dulu. & pause & exit /b 1)

if not exist venv (
  echo [1/3] Membuat virtual environment...
  python -m venv venv || (pause & exit /b 1)
)
call venv\Scripts\activate.bat

echo [2/3] Memasang library (bisa 5-15 menit, unduhan besar)...
python -m pip install --upgrade pip
pip install -r backend\python\requirements.txt || (echo Gagal memasang library. Lihat README bagian Troubleshooting. & pause & exit /b 1)

echo [3/3] Membuat backend\.env dengan kunci acak...
if not exist backend\.env (
  python backend\generate_env.py
) else (
  echo backend\.env sudah ada, dilewati.
)
echo.
echo Selesai. Selanjutnya: edit APP_BASE_URL di backend\.env bila nama folder berbeda, lalu jalankan start_python.bat
pause
