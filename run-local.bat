@echo off
setlocal

echo ============================================
echo  App CRM — Local Dev Server
echo ============================================
echo.

:: ---- تحرير المنافذ القديمة ----
echo [1/4] تحرير المنفذ 8000 (Laravel)...
for /f "tokens=5" %%P in ('netstat -ano 2^>nul ^| findstr ":8000 " ^| findstr "LISTENING"') do (
    echo       قتل PID %%P ...
    taskkill /PID %%P /F >nul 2>&1
)

echo [2/4] تحرير المنفذ 5173 (Vite)...
for /f "tokens=5" %%P in ('netstat -ano 2^>nul ^| findstr ":5173 " ^| findstr "LISTENING"') do (
    echo       قتل PID %%P ...
    taskkill /PID %%P /F >nul 2>&1
)

echo [3/4] تشغيل Laravel على http://127.0.0.1:8000 ...
start "Laravel :8000" cmd /k "cd /d "%~dp0" && php artisan serve --host=127.0.0.1 --port=8000"
timeout /t 2 /nobreak >nul

echo [4/4] تشغيل Vite (HMR) ...
start "Vite :5173" cmd /k "cd /d "%~dp0" && npm run dev"

echo.
echo ============================================
echo  Backend  : http://127.0.0.1:8000
echo  Vite HMR : ws://127.0.0.1:5173  (تلقائي)
echo ============================================
echo  افتح http://127.0.0.1:8000 في المتصفح.
echo  Ctrl+Shift+R لتفريغ الكاش عند أول تشغيل.
echo ============================================
echo.
pause
endlocal
