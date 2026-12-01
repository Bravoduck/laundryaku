param([string]$PhpPath = 'C:\xampp\php\php.exe', [switch]$Restart)

$ErrorActionPreference = 'Stop'
$taskProjectRoot = Split-Path $PSScriptRoot -Parent
$taskLaravelRoot = Join-Path $taskProjectRoot 'backend-laravel'
$taskInboxArtisan = Join-Path $taskLaravelRoot 'artisan'
if (!(Test-Path -LiteralPath $PhpPath)) { throw 'PHP is required for the WhatsApp inbox timer worker.' }
$taskInboxWorker = @(Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object {
    $_.CommandLine -like ('*' + $taskInboxArtisan + '*') -and $_.CommandLine -like '*whatsapp:maintain-inbox*--watch*' -and $_.CommandLine -notlike '*--no-send*'
})
if ($taskInboxWorker.Count) {
    $taskWorkerSources = @('app\Console\Commands\MaintainWhatsAppInbox.php',
        'app\Services\WhatsAppHandoffService.php', 'app\Services\WhatsAppInboxService.php',
        'app\Services\WhatsAppMediaService.php', 'app\Services\WhatsAppInteractionService.php', 'app\Models\WhatsAppMessage.php')
    $taskNewestWorkerSource = ($taskWorkerSources | ForEach-Object {
        Get-Item -LiteralPath (Join-Path $taskLaravelRoot $_)
    } | Sort-Object -Property LastWriteTime -Descending | Select-Object -First 1).LastWriteTime
    $taskOldInboxWorkers = @($taskInboxWorker | Where-Object { $Restart -or $_.CreationDate -lt $taskNewestWorkerSource })
    if (! $taskOldInboxWorkers.Count) {
        Write-Output "WhatsApp inbox timer worker is already running and current (PID $($taskInboxWorker[0].ProcessId))."
        return
    }
    foreach ($taskProcess in $taskOldInboxWorkers) { Stop-Process -Id $taskProcess.ProcessId -ErrorAction SilentlyContinue }
    Write-Output 'Updated inbox handling detected; reloading the timer worker.'
    if ($taskInboxWorker.Count -gt $taskOldInboxWorkers.Count) { return }
}
$taskInboxProcess = Start-Process -FilePath $PhpPath -ArgumentList @(('"' + $taskInboxArtisan + '"'), 'whatsapp:maintain-inbox', '--watch') -WorkingDirectory $taskLaravelRoot -WindowStyle Hidden -PassThru `
    -RedirectStandardOutput (Join-Path $taskLaravelRoot 'storage\logs\local-inbox.out.log') -RedirectStandardError (Join-Path $taskLaravelRoot 'storage\logs\local-inbox.err.log')
Write-Output "WhatsApp inbox timer worker started (PID $($taskInboxProcess.Id))."
