@echo off
title Laundryaku - Matikan Semua Layanan
setlocal enabledelayedexpansion

echo ==========================================================
echo        LAUNDRYAKU PROJECT - STOP ALL SERVICES
echo ==========================================================
echo   Menutup semua backend dan gateway bot secara rapi...
echo ==========================================================
echo.

:: 1. Hentikan WhatsApp Bot (Port 3001)
powershell -NoProfile -Command "$taskSupervisor = Join-Path ([IO.Path]::GetFullPath('%~dp0')) 'backend-whatsapp\supervisor.js'; Get-CimInstance Win32_Process -Filter \"Name='node.exe'\" | Where-Object { $_.CommandLine -like ('*' + $taskSupervisor + '*') } | ForEach-Object { Stop-Process -Id $_.ProcessId -ErrorAction SilentlyContinue }"
echo [1/3] Menghentikan WhatsApp Bot (Port 3001)...
for /f "tokens=5" %%a in ('netstat -aon ^| findstr ":3001 "') do (
    taskkill /f /pid %%a >nul 2>&1
)
echo [OK] Layanan WhatsApp Bot dihentikan.

echo.
:: 2. Hentikan Laravel Backend (Port 8000)
echo [2/3] Menghentikan Laravel Dashboard Admin (Port 8000)...
for /f "tokens=5" %%a in ('netstat -aon ^| findstr ":8000 "') do (
    taskkill /f /pid %%a >nul 2>&1
)
echo [OK] Layanan Laravel dihentikan.

:: Proses chatbot lokal memakai server PHP terpisah agar panel tetap responsif.
powershell -NoProfile -Command "$taskInboxArtisan = Join-Path ([IO.Path]::GetFullPath('%~dp0')) 'backend-laravel\artisan'; Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.CommandLine -like ('*' + $taskInboxArtisan + '*') -and $_.CommandLine -like '*whatsapp:maintain-inbox*--watch*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -ErrorAction SilentlyContinue }"
powershell -NoProfile -Command "$taskProjectRoot = [IO.Path]::GetFullPath('%~dp0'); Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.CommandLine -like ('*' + $taskProjectRoot + '*') -and $_.CommandLine -match '-S\s+127\.0\.0\.1:8002\b' } | ForEach-Object { Stop-Process -Id $_.ProcessId -ErrorAction SilentlyContinue }"

echo.
:: 3. Hentikan FastAPI NLP Backend (Port 8001)
echo [3/3] Menghentikan FastAPI NLP Engine (Port 8001)...
for /f "tokens=5" %%a in ('netstat -aon ^| findstr ":8001 "') do (
    taskkill /f /pid %%a >nul 2>&1
)
echo [OK] Layanan FastAPI dihentikan.

echo.
echo ==========================================================
echo   SEMUA LAYANAN LAUNDRYAKU TELAH BERHASIL DIMATIKAN!
echo   (Catatan: Database MySQL di XAMPP tetap dibiarkan aktif)
echo ==========================================================
echo.
timeout /t 3 >nul
exit
