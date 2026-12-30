@echo off
rem Runs the site on this computer. Start MySQL in the XAMPP Control Panel first.
cd /d "%~dp0"
echo Open http://localhost:8000 in your browser. Press Ctrl+C here to stop.
C:\xampp\php\php.exe -S localhost:8000
pause
