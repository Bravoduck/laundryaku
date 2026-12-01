@echo off
title Laundryaku - Backend Laravel (Admin and API)
cd /d "%~dp0"

echo ===================================================
echo   Menjalankan Backend Laravel (Port 8000)
echo   Dashboard Admin: http://127.0.0.1:8000/admin
echo   Email Admin    : admin@laundryaku.test
echo   Password       : password
echo ===================================================
echo.

powershell -NoProfile -File "%~dp0scripts\start_local_services.ps1" -OnlyLaravel
pause
