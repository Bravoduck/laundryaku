@echo off
title Laundryaku - Backend FastAPI (NLP Cosine Similarity)
cd /d "%~dp0backend-fastapi"

echo ===================================================
echo   Menjalankan Backend FastAPI (Port 8001)
echo ===================================================
echo.

if not exist "venv\Scripts\python.exe" (
    echo [ERROR] Virtual environment tidak ditemukan di backend-fastapi\venv!
    pause
    exit /b 1
)

"%~dp0backend-fastapi\venv\Scripts\python.exe" "%~dp0scripts\configure_local_chatbot.py"
if errorlevel 1 exit /b 1
powershell -NoProfile -Command "if (Get-NetTCPConnection -State Listen -LocalPort 8001 -ErrorAction SilentlyContinue) { exit 0 } else { exit 1 }"
if not errorlevel 1 (
    echo [INFO] Port 8001 sudah digunakan. Proses yang ada tetap berjalan.
    exit /b 0
)

echo Menjalankan Uvicorn server di http://127.0.0.1:8001...
echo.
.\venv\Scripts\python.exe -m uvicorn main:app --host 127.0.0.1 --port 8001 --reload
pause
