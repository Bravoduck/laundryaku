param(
    [string]$PhpPath = 'C:\xampp\php\php.exe',
    [switch]$OnlyLaravel,
    [int]$LaravelPort = 8000,
    [int]$ChatbotPort = 8002,
    [int]$FastApiPort = 8001
)

$ErrorActionPreference = 'Stop'
if ($LaravelPort -eq $ChatbotPort) { throw 'The panel and chatbot worker must use different ports.' }
function Test-LocalServicePort([int]$Port) {
    $taskClient = New-Object System.Net.Sockets.TcpClient
    try {
        $taskConnecting = $taskClient.ConnectAsync('127.0.0.1', $Port)
        return ($taskConnecting.Wait(500) -and $taskClient.Connected)
    } catch {
        return $false
    } finally {
        $taskClient.Dispose()
    }
}
$taskProjectRoot = Split-Path $PSScriptRoot -Parent
$taskLaravelRoot = Join-Path $taskProjectRoot 'backend-laravel'
$taskPythonRoot = Join-Path $taskProjectRoot 'backend-fastapi'
$taskPythonPath = Join-Path $taskPythonRoot 'venv\Scripts\python.exe'
if (!(Test-Path -LiteralPath $PhpPath) -or !(Test-Path -LiteralPath $taskPythonPath)) {
    throw 'PHP or the project Python virtual environment is missing.'
}

& $taskPythonPath (Join-Path $PSScriptRoot 'configure_local_chatbot.py') --chatbot-worker-port $ChatbotPort
if ($LASTEXITCODE -ne 0) { throw 'Service tokens could not be configured.' }

Push-Location $taskLaravelRoot
try {
    foreach ($taskCacheCommand in @('config:clear', 'route:cache', 'view:cache', 'filament:cache-components', 'icons:cache')) {
        & $PhpPath artisan $taskCacheCommand --no-ansi >$null 2>&1
        if ($LASTEXITCODE -ne 0) { throw "Application startup preparation failed: $taskCacheCommand" }
    }
} finally {
    Pop-Location
}

foreach ($taskService in @(@{ Name = 'local-server'; Port = $LaravelPort }, @{ Name = 'local-chatbot'; Port = $ChatbotPort })) {
    $taskRouter = Join-Path $taskLaravelRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
    $taskOldPhp = @(Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object {
        $_.CommandLine -like ('*' + $taskRouter + '*') -and
        $_.CommandLine -match ('127\.0\.0\.1:' + $taskService.Port + '(\s|$)') -and
        ($_.CommandLine -notmatch 'upload_max_filesize=64M' -or $_.CommandLine -notmatch 'post_max_size=72M')
    })
    foreach ($taskProcess in $taskOldPhp) { Stop-Process -Id $taskProcess.ProcessId -ErrorAction SilentlyContinue }
    if ($taskOldPhp.Count) {
        for ($taskPortAttempt = 0; $taskPortAttempt -lt 10 -and (Test-LocalServicePort $taskService.Port); $taskPortAttempt++) {
            Start-Sleep -Milliseconds 100
        }
        Write-Output "Updated upload limits detected; reloading Laravel $($taskService.Name)."
    }
    if (!(Test-LocalServicePort $taskService.Port)) {
        $taskPhpArgs = @('-d', 'upload_max_filesize=64M', '-d', 'post_max_size=72M', '-d', 'max_execution_time=180')
        $taskOpCachePath = Join-Path (Split-Path $PhpPath -Parent) 'ext\php_opcache.dll'
        $taskPhpModules = & $PhpPath -m
        if ($taskPhpModules -notcontains 'Zend OPcache' -and (Test-Path -LiteralPath $taskOpCachePath)) {
            $taskPhpArgs += @('-d', ('zend_extension="' + $taskOpCachePath + '"'))
        }
        $taskPhpArgs += @('-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=0', '-d', 'realpath_cache_size=4096K')
        $taskRouter = Join-Path $taskLaravelRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
        $taskPhpArgs += @('-S', "127.0.0.1:$($taskService.Port)", '-t', '.', ('"' + $taskRouter + '"'))
        $taskLaravelProcess = Start-Process -FilePath $PhpPath -ArgumentList $taskPhpArgs -WorkingDirectory (Join-Path $taskLaravelRoot 'public') -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput (Join-Path $taskLaravelRoot "storage\logs\$($taskService.Name).out.log") -RedirectStandardError (Join-Path $taskLaravelRoot "storage\logs\$($taskService.Name).err.log")
        Write-Output "Laravel $($taskService.Name) started on port $($taskService.Port) (PID $($taskLaravelProcess.Id))."
    } else {
        Write-Output "Laravel port $($taskService.Port) is already in use; existing process kept."
    }
}

# Human takeover deadlines continue even when every browser tab is closed.
& (Join-Path $PSScriptRoot 'start_whatsapp_inbox_worker.ps1') -PhpPath $PhpPath

if (!$OnlyLaravel -and !(Test-LocalServicePort $FastApiPort)) {
    $taskPythonArgs = @('-m', 'uvicorn', 'main:app', '--app-dir', ('"' + $taskPythonRoot + '"'), '--host', '127.0.0.1', '--port', $FastApiPort)
    $taskFastApiProcess = Start-Process -FilePath $taskPythonPath -ArgumentList $taskPythonArgs -WorkingDirectory $taskPythonRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $taskPythonRoot 'local-server.out.log') -RedirectStandardError (Join-Path $taskPythonRoot 'local-server.err.log')
    Write-Output "FastAPI started locally (PID $($taskFastApiProcess.Id)); initial index loading may take a moment."
} elseif (!$OnlyLaravel) {
    Write-Output "FastAPI port $FastApiPort is already in use; existing process kept."
}
Write-Output "Dashboard: http://127.0.0.1:$LaravelPort/admin"
& (Join-Path $PSScriptRoot 'start_whatsapp_service.ps1')
Write-Output 'WhatsApp runs in the background; manage pairing, recovery, and logout from the panel.'
