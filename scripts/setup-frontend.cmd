@echo off
cd /d "%~dp0\.."
echo Installing dependencies (npm install)...
call npm install
if errorlevel 1 (
  echo If you see "Invalid Version", delete package-lock.json and run: npm install
  exit /b 1
)
echo Building (npm run build)...
call npm run build
if errorlevel 1 exit /b 1
echo Done. Frontend ready.
