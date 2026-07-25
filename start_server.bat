@echo off
title SUNFRA Attendance Tracker Local Server
echo ===================================================
echo   SUNFRA Attendance Tracker - Local Server Launcher
echo ===================================================
echo.
echo 1. Checking if PHP is installed...
set PHP_CMD=php
where php >nul 2>nul
if %errorlevel% neq 0 (
    if exist "%~dp0php\php.exe" (
        set PHP_CMD="%~dp0php\php.exe"
        echo [OK] Using portable local PHP.
    ) else (
        echo [!] PHP is not installed or not in your system PATH.
        echo.
        echo We are currently downloading portable PHP for you in the background.
        echo Please wait 1-2 minutes, then run this batch file again!
        echo.
        pause
        exit
    )
) else (
    echo [OK] PHP found in system PATH!
)

echo.
echo Starting server on http://localhost:8082...
echo.
echo    >>> Local Web Server: http://localhost:8082
echo    >>> Database Host:   145.223.17.70 (Remote MySQL)
echo.
echo Press Ctrl+C in this window to stop the server.
echo.

# Open browser automatically to the installer page
start "" "http://localhost:8082/install.php"

# Start built-in PHP server
%PHP_CMD% -S localhost:8082
