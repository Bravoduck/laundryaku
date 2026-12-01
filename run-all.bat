@echo off
title Laundryaku - Launcher Semua Layanan
setlocal enabledelayedexpansion

echo ==========================================================
echo        LAUNDRYAKU PROJECT - ALL-IN-ONE LAUNCHER
echo ==========================================================
echo.

:: 1. Cek MySQL
echo [1/4] Memeriksa status MySQL di port 3306...
netstat -ano | findstr /c:":3306 " >nul
if %errorlevel% neq 0 (
    echo [INFO] MySQL belum aktif. Mencoba menyalakan MySQL dari XAMPP...
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        start "" /b "C:\xampp\mysql\bin\mysqld.exe" --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
        ping 127.0.0.1 -n 3 >nul
    ) else (
        echo [PERINGATAN] Silakan buka XAMPP Control Panel dan nyalakan MySQL terlebih dahulu!
        pause
    )
) else (
    echo [OK] MySQL sudah aktif di port 3306.
)

echo.
:: 2 dan 3. Backend lokal dengan cache tampilan, komponen dan OPcache
echo [2/4] Menyiapkan FastAPI dan token layanan...
echo [3/4] Menjalankan Laravel dengan optimasi dashboard...
powershell -NoProfile -File "%~dp0scripts\start_local_services.ps1"
if errorlevel 1 (
    echo [ERROR] Backend belum dapat dijalankan. Periksa pesan di atas.
    pause
    exit /b 1
)
ping 127.0.0.1 -n 2 >nul

echo.
:: 4. WhatsApp dikelola otomatis oleh aplikasi.
echo [4/4] WhatsApp berjalan di latar belakang. Kelola perangkat melalui panel.

echo.
echo ==========================================================
echo   SEMUA LAYANAN TELAH DIJALANKAN!
echo ==========================================================
echo   * Admin Panel : http://127.0.0.1:8000/admin
echo   * Login Email : admin@laundryaku.test
echo   * Password    : password
echo   * API FastAPI : http://127.0.0.1:8001/docs
echo   * WhatsApp Bot: http://127.0.0.1:3001
echo ==========================================================
echo.
echo Membuka dashboard admin di browser...
start http://127.0.0.1:8000/admin

pause
