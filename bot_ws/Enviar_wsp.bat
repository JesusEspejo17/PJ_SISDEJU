@echo off
cd /d "C:\xampp\htdocs\Sistemas\SISDEJU\bot_ws"

:try
echo [%time%] Ejecutando bot...
"C:\Users\PJUDICIAL2\AppData\Local\Programs\Python\Python313\python.exe" bot_ws.py
set rc=%ERRORLEVEL%

if %rc% equ 0 (
    exit /b 0
) else (
    timeout /t 5 /nobreak >nul
    goto try
)
