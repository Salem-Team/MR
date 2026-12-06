@echo off
setlocal EnableExtensions

rem Windows double-click launcher for push-and-safe-deploy.sh
rem Usage:
rem   - Double click this file
rem   - Or run in terminal: deployment\scripts\push-and-safe-deploy.cmd

set "BASH_EXE=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%BASH_EXE%" (
  echo [ERROR] Git Bash not found at:
  echo         %BASH_EXE%
  echo.
  echo Install Git for Windows, then try again.
  pause
  exit /b 1
)

set "SCRIPT_DIR=%~dp0"
set "REPO_ROOT=%SCRIPT_DIR%..\.."

rem Defaults for convenient double-click behavior.
if "%BRANCH%"=="" set "BRANCH=main"
if "%AUTO_COMMIT%"=="" set "AUTO_COMMIT=1"
if "%DRY_RUN%"=="" set "DRY_RUN=0"

echo ===========================================
echo   push-and-safe-deploy (double-click mode)
echo ===========================================
echo Repo   : %REPO_ROOT%
echo Branch : %BRANCH%
echo Auto   : %AUTO_COMMIT%
echo DryRun : %DRY_RUN%
echo.

pushd "%REPO_ROOT%" >nul
"%BASH_EXE%" -lc "cd \"$PWD\" && export BRANCH=\"%BRANCH%\" AUTO_COMMIT=\"%AUTO_COMMIT%\" DRY_RUN=\"%DRY_RUN%\" && bash deployment/scripts/push-and-safe-deploy.sh"
set "EXIT_CODE=%ERRORLEVEL%"
popd >nul

echo.
if not "%EXIT_CODE%"=="0" (
  echo [FAILED] Deployment script exited with code %EXIT_CODE%.
  pause
  exit /b %EXIT_CODE%
)

echo [OK] Deployment completed successfully.
pause
exit /b 0
