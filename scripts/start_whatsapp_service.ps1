param([string]$NodePath = 'node', [int]$Port = 3001, [switch]$Restart)
$ErrorActionPreference = 'Stop'
$taskProjectRoot = Split-Path $PSScriptRoot -Parent
$taskGatewayRoot = Join-Path $taskProjectRoot 'backend-whatsapp'
$taskSupervisorPath = Join-Path $taskGatewayRoot 'supervisor.js'
$taskWorkerPath = Join-Path $taskGatewayRoot 'index.js'
$taskNodeBinary = (Get-Command $NodePath -ErrorAction Stop).Source
$taskExisting = @(Get-CimInstance Win32_Process -Filter "Name='node.exe'" | Where-Object {
    $_.CommandLine -like ('*' + $taskSupervisorPath + '*')
})
$taskWorkers = @(Get-CimInstance Win32_Process -Filter "Name='node.exe'" | Where-Object {
    $_.CommandLine -like ('*' + $taskWorkerPath + '*')
})
$taskNewestSource = (Get-ChildItem -LiteralPath $taskGatewayRoot -File | Where-Object {
    $_.Extension -eq '.js' -or $_.Name -in @('package.json', 'package-lock.json')
} | Sort-Object -Property LastWriteTime -Descending | Select-Object -First 1).LastWriteTime
$taskOldWorkers = @($taskWorkers | Where-Object { $_.CreationDate -lt $taskNewestSource })
$taskOldSupervisors = @($taskExisting | Where-Object {
    $_.CreationDate -lt (Get-Item -LiteralPath $taskSupervisorPath).LastWriteTime
})
if ($Restart -or $taskOldSupervisors.Count) {
    # Only processes launched from this project's exact entry points are replaced.
    foreach ($taskProcess in $taskExisting) { Stop-Process -Id $taskProcess.ProcessId -ErrorAction SilentlyContinue }
    foreach ($taskProcess in $taskWorkers) { Stop-Process -Id $taskProcess.ProcessId -ErrorAction SilentlyContinue }
    Start-Sleep -Milliseconds 300
    Write-Output 'WhatsApp runtime refreshed; linked account and inbox retained.'
} elseif ($taskOldWorkers.Count) {
    foreach ($taskProcess in $taskOldWorkers) { Stop-Process -Id $taskProcess.ProcessId -ErrorAction SilentlyContinue }
    if ($taskExisting.Count) {
        Write-Output 'Updated WhatsApp code detected; background recovery is reloading the worker.'
        return
    }
} elseif ($taskExisting.Count) {
    Write-Output 'WhatsApp background recovery is active and current.'
    return
} elseif ($taskWorkers.Count) {
    Write-Output 'Existing project gateway is active and current.'
    return
}
$taskClient = New-Object System.Net.Sockets.TcpClient
try {
    if ($taskClient.ConnectAsync('127.0.0.1', $Port).Wait(300) -and $taskClient.Connected) {
        Write-Output 'Existing gateway is active.'; return
    }
} catch {} finally { $taskClient.Dispose() }
$taskLogRoot = Join-Path $taskGatewayRoot '.runtime'
New-Item -ItemType Directory -Path $taskLogRoot -Force | Out-Null
Start-Process -FilePath $taskNodeBinary -ArgumentList @(('"' + $taskSupervisorPath + '"')) -WorkingDirectory $taskGatewayRoot -WindowStyle Hidden `
    -RedirectStandardOutput (Join-Path $taskLogRoot 'service.out.log') -RedirectStandardError (Join-Path $taskLogRoot 'service.err.log') | Out-Null
Write-Output 'WhatsApp background recovery started.'
