@echo off
rem Starts everything on this computer only. Close the four windows to stop.
cd /d "%~dp0backend"
start "Agriwyze site" cmd /k php artisan serve --host=127.0.0.1 --port=8000
start "Agriwyze worker" cmd /k php artisan queue:work --timeout=600 --tries=1
start "Agriwyze daily jobs" cmd /k php artisan schedule:work
cd /d "%~dp0mobile"
start "Agriwyze app preview" cmd /k npx expo start --web --port 8081 --localhost
timeout /t 15 /nobreak >nul
start "" http://localhost:8000
start "" http://localhost:8081
