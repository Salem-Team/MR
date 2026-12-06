@echo off
chcp 65001 >nul
echo ========================================
echo   Default Company - تشغيل الباك اند + الفرونت
echo ========================================
echo.
echo افتح المتصفح على: http://127.0.0.1:8001
echo.
echo أوقف التشغيل بـ Ctrl+C في كل نافذة
echo.
start "Laravel 8001" cmd /k "cd /d "%~dp0" && php artisan serve --port=8001"
timeout /t 2 /nobreak >nul
start "Vite" cmd /k "cd /d "%~dp0" && npm run dev"
echo.
echo تم فتح نافذتين: Laravel على 8001 و Vite للفرونت.
echo انتظر حتى تظهر رسالة Vite "ready" ثم افتح http://127.0.0.1:8001
echo.
echo للإنتاج و أوبتميز عالي راجع ملف OPTIMIZATION.md
pause
