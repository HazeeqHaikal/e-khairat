@echo off
echo Stopping Apache...
net stop Apache2.4
if %errorlevel% neq 0 (
    echo Trying via XAMPP control...
    "C:\xampp\apache\bin\httpd.exe" -k stop
)
echo Apache stopped.
pause
