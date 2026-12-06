@echo off
setlocal enableextensions

cd /d "%~dp0"

set "SCRIPT_PATH=deployment/scripts/push-and-safe-deploy.sh"
if not exist "%SCRIPT_PATH%" (
  echo [ERROR] Missing script: %SCRIPT_PATH%
  pause
  exit /b 1
)

set "BASH_EXE=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%BASH_EXE%" set "BASH_EXE=%ProgramFiles(x86)%\Git\bin\bash.exe"
if not exist "%BASH_EXE%" set "BASH_EXE="

if not defined BASH_EXE (
  where bash >nul 2>nul
  if not errorlevel 1 (
    set "BASH_EXE=bash"
  )
)

if not defined BASH_EXE (
  echo [ERROR] Git Bash was not found.
  echo Install Git for Windows, then retry.
  pause
  exit /b 1
)

echo ============================================================
echo Running safe deploy launcher...
echo - Auto commit: enabled
echo - Push to GitHub, verify origin matches local, then deploy
echo - Server: DB backup first, then git pull + build + migrate
echo - Docs: deployment\RUN-PUSH-AND-SAFE-DEPLOY.md
echo ============================================================
echo.

set "DRY_RUN=0"
set "RUN_MIGRATIONS=1"
set "AUTO_COMMIT=1"
set "COMMIT_MESSAGE=chore: auto commit before safe deploy"

"%BASH_EXE%" "%SCRIPT_PATH%"
set "EXIT_CODE=%ERRORLEVEL%"

echo.
if "%EXIT_CODE%"=="0" (
  echo [OK] push-and-safe-deploy completed successfully.
) else (
  echo [FAILED] push-and-safe-deploy exited with code %EXIT_CODE%.
)

pause
exit /b %EXIT_CODE%
