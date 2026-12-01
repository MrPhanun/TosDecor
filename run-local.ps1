# Starts the Khmer New Year Decoration shop on this PC: MySQL (XAMPP) + Laravel API (:8100) + web client (:3100), then opens the browser.
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
if (-not (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue)) {
  Start-Process "C:\xampp\mysql\bin\mysqld.exe" -ArgumentList "--defaults-file=C:\xampp\mysql\bin\my.ini","--standalone" -WindowStyle Hidden; Start-Sleep 10
}
if (-not (Get-NetTCPConnection -LocalPort 8100 -State Listen -ErrorAction SilentlyContinue)) {
  # Local MySQL root has no password. '(empty)' because $env:X = '' DELETES the variable on Windows,
  # which made Laravel fall back to the DB_PASSWORD in backend\.env (-> "Access denied ... using password: YES").
  $env:DB_PASSWORD = '(empty)'
  $env:PHP_CLI_SERVER_WORKERS = '4'
  $env:UPLOAD_PATH = "$root\frontend\public\uploads"
  Start-Process php -ArgumentList "artisan","serve","--host=127.0.0.1","--port=8100" -WorkingDirectory "$root\backend" -WindowStyle Hidden
  Remove-Item Env:DB_PASSWORD, Env:PHP_CLI_SERVER_WORKERS, Env:UPLOAD_PATH
}
if (-not (Get-NetTCPConnection -LocalPort 3100 -State Listen -ErrorAction SilentlyContinue)) {
  Start-Process node -ArgumentList "server.js" -WorkingDirectory "$root\frontend" -WindowStyle Hidden
}
Start-Sleep 4
Start-Process "http://localhost:3100"
"Tos Decor is running -> http://localhost:3100"
