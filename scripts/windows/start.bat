@echo off
echo Starting FYP project (XAMPP Apache)...
net start Apache2.4
if %errorlevel% neq 0 (
    echo Trying via XAMPP control...
    "C:\xampp\apache\bin\httpd.exe" -k start
)
echo Done. Visit: http://localhost/fyp/
pause
