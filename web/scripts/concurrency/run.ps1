<#
.SYNOPSIS
  Races real PHP processes against MySQL to prove the booking engine cannot double-book.

.DESCRIPTION
  For each scenario: reset the TEST database (doctorapp_test), create fixtures, start N worker
  processes, hold them at a barrier until every one is booted, release them simultaneously,
  then verify the database invariants. Never touches the real `doctorapp` database.

.EXAMPLE
  powershell -File scripts\concurrency\run.ps1 -Workers 12 -Rounds 3
#>
param(
    [int] $Workers = 12,
    [int] $Rounds = 2,
    [string] $Php = 'C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe'
)

$ErrorActionPreference = 'Stop'
$root = Resolve-Path (Join-Path $PSScriptRoot '..\..')
Set-Location $root

$scenarios = 'same_slot', 'distinct_slots', 'overlap_buffer', 'same_patient'
$allOk = $true

foreach ($scenario in $scenarios) {
    for ($round = 1; $round -le $Rounds; $round++) {
        $dir = Join-Path $env:TEMP ("doctorapp-race-{0}-{1}-{2}" -f $scenario, $round, [guid]::NewGuid().ToString('N').Substring(0, 6))
        New-Item -ItemType Directory -Path $dir | Out-Null
        $tasks = Join-Path $dir 'tasks.json'

        & $Php scripts\concurrency\prepare.php $scenario $Workers $tasks | Out-Null
        if ($LASTEXITCODE -ne 0) { throw "prepare failed for $scenario" }

        $procs = foreach ($i in 0..($Workers - 1)) {
            Start-Process -FilePath $Php -ArgumentList @('scripts\concurrency\worker.php', $tasks, $i, $dir) `
                -WorkingDirectory $root -NoNewWindow -PassThru `
                -RedirectStandardError (Join-Path $dir "err-$i.txt")
        }

        # Barrier: wait until every worker has booted Laravel, then release them all at once.
        $deadline = (Get-Date).AddSeconds(90)
        while ((Get-ChildItem $dir -Filter 'ready-*').Count -lt $Workers) {
            if ((Get-Date) -gt $deadline) { throw "workers did not all become ready for $scenario" }
            Start-Sleep -Milliseconds 100
        }
        New-Item -ItemType File -Path (Join-Path $dir 'go') | Out-Null

        $procs | Wait-Process -Timeout 120

        $json = & $Php scripts\concurrency\verify.php $tasks $dir
        $ok = ($LASTEXITCODE -eq 0)
        $summary = $json | ConvertFrom-Json
        '{0,-15} round {1}: workers={2} booked={3} rejected={4} errors={5} active_in_db={6} max={7}ms  {8}' -f `
            $scenario, $round, $summary.workers, $summary.booked, $summary.rejected, $summary.errors, $summary.active_in_db, $summary.max_ms, $(if ($ok) { 'PASS' } else { 'FAIL' })
        if (-not $ok) { $allOk = $false; $summary.failures | ForEach-Object { "    - $_" } }

        Remove-Item $dir -Recurse -Force -ErrorAction SilentlyContinue
    }
}

if ($allOk) { Write-Output "`nAll concurrency scenarios passed." } else { Write-Output "`nCONCURRENCY FAILURES DETECTED."; exit 1 }
