@echo off
title Laundryaku - Reset Session WhatsApp
cd /d "%~dp0backend-whatsapp"

echo ===================================================
echo   Reset Sesi WhatsApp (Hapus cache auth)
echo ===================================================
echo.
echo Langkah ini akan menghapus session login lama WhatsApp di folder baileys_auth.
echo Anda akan diminta scan QR code baru saat menjalankan bot berikutnya.
echo.
set /p CONFIRM=Apakah Anda yakin ingin mereset sesi WhatsApp? (Y/N): 
if /i "%CONFIRM%" neq "Y" (
    echo Dibatalkan.
    pause
    exit /b 0
)

if exist "baileys_auth" (
    rmdir /s /q "baileys_auth"
    mkdir "baileys_auth"
    echo [OK] Sesi WhatsApp berhasil direset!
) else (
    mkdir "baileys_auth"
    echo [OK] Folder baileys_auth siap.
)

echo.
echo Silakan jalankan start-whatsapp.bat untuk scan QR code baru.
pause
