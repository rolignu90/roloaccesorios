@echo off
rem Instala el agente de caja Rolo: lo descarga, lo agrega al inicio de Windows y lo inicia.
setlocal
set "DEST=%LOCALAPPDATA%\RoloAgenteCaja"
set "SCRIPT=%DEST%\rolo-agente-caja.ps1"

if not exist "%DEST%" mkdir "%DEST%"
echo Descargando agente...
powershell -NoProfile -ExecutionPolicy Bypass -Command "[Net.ServicePointManager]::SecurityProtocol = 'Tls12'; Invoke-WebRequest -UseBasicParsing 'https://ventas.roloaccesorios.com/downloads/rolo-agente-caja.ps1' -OutFile '%SCRIPT%'"
if errorlevel 1 (
    echo No se pudo descargar el agente. Revisa la conexion a internet.
    pause
    exit /b 1
)

echo Agregando al inicio de Windows...
powershell -NoProfile -ExecutionPolicy Bypass -Command "$s = (New-Object -ComObject WScript.Shell).CreateShortcut([Environment]::GetFolderPath('Startup') + '\Rolo agente de caja.lnk'); $s.TargetPath = 'powershell.exe'; $s.Arguments = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File \"%SCRIPT%\"'; $s.WindowStyle = 7; $s.Save()"

echo Iniciando agente...
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"Name='powershell.exe'\" | Where-Object { $_.CommandLine -like '*rolo-agente-caja.ps1*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }"
start "" powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%SCRIPT%"

timeout /t 3 /nobreak >nul
powershell -NoProfile -Command "try { $r = Invoke-RestMethod http://localhost:17777/status; Write-Host ('Agente listo. Impresora: ' + $r.printer) } catch { Write-Host 'El agente no respondio. Revisa que haya una impresora predeterminada.' }"
echo.
pause
