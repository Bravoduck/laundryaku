@echo off
title Laundryaku - Backend WhatsApp (Baileys Bot)
cd /d "%~dp0backend-whatsapp"

echo ===================================================
echo   Menjalankan Backend WhatsApp Bot (Port 3001)
echo   Pastikan Laravel (Port 8000) sudah berjalan!
echo ===================================================
echo.

"%~dp0backend-fastapi\venv\Scripts\python.exe" "%~dp0scripts\configure_local_chatbot.py"
if errorlevel 1 exit /b 1
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\start_whatsapp_inbox_worker.ps1"
if errorlevel 1 exit /b 1
powershell -NoProfile -Command "if (Get-NetTCPConnection -State Listen -LocalPort 3001 -ErrorAction SilentlyContinue) { exit 0 } else { exit 1 }"
if not errorlevel 1 (
    echo [INFO] Port 3001 sudah digunakan. Proses yang ada tetap berjalan.
    exit /b 0
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\start_whatsapp_service.ps1"
exit /b %errorlevel%
