@echo off
REM Menjalankan layanan Face Recognition (Flask) di http://127.0.0.1:5000
REM Biarkan jendela ini terbuka selama aplikasi dipakai.
cd /d "%~dp0"
if not exist venv\Scripts\activate.bat (
  echo Jalankan setup_windows.bat terlebih dahulu.
  pause
  exit /b 1
)
call venv\Scripts\activate.bat
cd backend\python
python app.py
pause
