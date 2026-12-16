@echo off
rem Shows the new screens (not yet live) from this computer. Nothing here touches the live site.
rem Double click to start. Close the window to stop.
rem The settings below copy the live server (docker\php-custom.ini) and load the picture library (gd)
rem for this run only, so no PHP setting on this computer is changed.
setlocal
set "PHP=F:\php\php.exe"
if not exist "%PHP%" set "PHP=php"

netstat -ano | findstr /r /c:":8123 .*LISTENING" >nul && (
  echo Something is already using port 8123. Close the other server window first.
  pause
  exit /b 1
)

cd /d "%~dp0..\public"
echo.
echo   Open this in your browser:  http://127.0.0.1:8123
echo   Keep this window open during the demo. Close it to stop.
echo.
"%PHP%" -d extension=gd -d upload_max_filesize=16M -d post_max_size=20M -d memory_limit=256M -S 127.0.0.1:8123 "%~dp0..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"
pause
