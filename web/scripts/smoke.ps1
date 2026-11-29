<#
.SYNOPSIS
  End-to-end smoke test against a RUNNING Doctor Around (real HTTP, real sessions, CSRF, compiled assets).

.DESCRIPTION
  Requires the development seed (php artisan migrate:fresh --seed) and the shared dev password.
  Walks the core journey: patient signs in, finds a doctor, books, views and cancels; doctor and admin
  sign in and open their portals; the API issues tokens and enforces authorization.

.EXAMPLE
  php artisan serve    # or: php -S 127.0.0.1:8099 -t public
  powershell -File scripts\smoke.ps1 -BaseUrl http://127.0.0.1:8099 -Password 'Dev-Pass-12345'
#>
param(
    [string] $BaseUrl = 'http://127.0.0.1:8099',
    [Parameter(Mandatory)] [string] $Password
)

$ErrorActionPreference = 'Stop'
$script:fail = 0

function Check([string] $name, [bool] $ok, [string] $detail = '') {
    if ($ok) { Write-Host ("  PASS  {0}" -f $name) -ForegroundColor Green }
    else { Write-Host ("  FAIL  {0}  {1}" -f $name, $detail) -ForegroundColor Red; $script:fail++ }
}

function Get-Token([string] $html) { if ($html -match 'name="_token" value="([^"]+)"') { $Matches[1] } else { throw 'CSRF token not found' } }

function Login($session, [string] $path, [string] $email) {
    $page = Invoke-WebRequest "$BaseUrl$path" -WebSession $session -UseBasicParsing
    $body = @{ _token = (Get-Token $page.Content); email = $email; password = $Password }
    return Invoke-WebRequest "$BaseUrl$path" -Method Post -Body $body -WebSession $session -UseBasicParsing -MaximumRedirection 5
}

function Try-Get($session, [string] $path) {
    try { return Invoke-WebRequest "$BaseUrl$path" -WebSession $session -UseBasicParsing -MaximumRedirection 0 }
    catch { return $_.Exception.Response }
}

function Status($r) { if ($r -is [Microsoft.PowerShell.Commands.WebResponseObject]) { [int]$r.StatusCode } else { [int]$r.StatusCode } }

Write-Host "`n== Public ==" -ForegroundColor Cyan
$anon = New-Object Microsoft.PowerShell.Commands.WebRequestSession
Check 'landing page' ((Invoke-WebRequest "$BaseUrl/" -UseBasicParsing).StatusCode -eq 200)
$login = Invoke-WebRequest "$BaseUrl/login" -WebSession $anon -UseBasicParsing
Check 'login page serves compiled CSS' ($login.Content -match '/build/assets/app-.*\.css')
$css = [regex]::Match($login.Content, '/build/assets/app-[^"]+\.css').Value
Check 'compiled CSS is reachable' ((Invoke-WebRequest "$BaseUrl$css" -UseBasicParsing).StatusCode -eq 200)
Check 'security headers present' ($login.Headers['X-Frame-Options'] -eq 'DENY' -and $login.Headers['X-Content-Type-Options'] -eq 'nosniff')
Check 'guest is redirected from /patient' ((Status (Try-Get $anon '/patient')) -eq 302)

Write-Host "`n== Patient journey ==" -ForegroundColor Cyan
$pat = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$r = Login $pat '/login' 'priya@doctorapp.test'
Check 'patient signs in and lands on dashboard' ($r.Content -match 'Your next appointment')

$docs = Invoke-WebRequest "$BaseUrl/patient/doctors" -WebSession $pat -UseBasicParsing
Check 'doctor directory lists seeded doctors' ($docs.Content -match 'Asha Menon')
$doctorId = [regex]::Match($docs.Content, '/patient/doctors/(\d+)').Groups[1].Value
$profile = Invoke-WebRequest "$BaseUrl/patient/doctors/$doctorId" -WebSession $pat -UseBasicParsing
Check 'doctor profile shows the slot picker' ($profile.Content -match 'slotPicker')

$dates = (Invoke-RestMethod "$BaseUrl/api/v1/doctors/$doctorId/dates").data
Check 'API returns bookable dates' ($dates.Count -gt 0)
# Book a few days out: slots inside the cancellation deadline (24h by default) cannot be cancelled, by design.
$date = $dates[[Math]::Min(3, $dates.Count - 1)].date
$slots = (Invoke-RestMethod "$BaseUrl/api/v1/doctors/$doctorId/slots?date=$date").data
$slot = $slots | Where-Object { $_.available } | Select-Object -First 1
Check 'API returns an available slot' ($null -ne $slot)

$form = @{ _token = (Get-Token $profile.Content); doctor_id = $doctorId; starts_at = $slot.starts_at; mode = 'video'; note = 'Smoke test booking' }
$review = Invoke-WebRequest "$BaseUrl/patient/booking/review" -Method Post -Body $form -WebSession $pat -UseBasicParsing
Check 'review step renders fee, policy and idempotency key' ($review.Content -match 'Review your booking' -and $review.Content -match 'idempotency_key')
$key = [regex]::Match($review.Content, 'name="idempotency_key" value="([^"]+)"').Groups[1].Value

$confirm = @{} + $form
$confirm['_token'] = Get-Token $review.Content
$confirm['idempotency_key'] = $key
$done = Invoke-WebRequest "$BaseUrl/patient/booking" -Method Post -Body $confirm -WebSession $pat -UseBasicParsing -MaximumRedirection 5
Check 'booking confirmed' ($done.Content -match "You're booked|You&#039;re booked")
$apptId = [regex]::Match($done.BaseResponse.ResponseUri.AbsolutePath, '/booking/(\d+)/success').Groups[1].Value
Check 'got appointment id' ($apptId -ne '')

$again = Invoke-WebRequest "$BaseUrl/patient/booking" -Method Post -Body $confirm -WebSession $pat -UseBasicParsing -MaximumRedirection 5
Check 'double-submit with same key is idempotent' ($again.BaseResponse.ResponseUri.AbsolutePath -match "/booking/$apptId/success")

$taken = Invoke-RestMethod "$BaseUrl/api/v1/doctors/$doctorId/slots?date=$date"
$now = $taken.data | Where-Object { $_.starts_at -eq $slot.starts_at }
Check 'booked slot is now unavailable to everyone' ($now.available -eq $false -and $now.state -eq 'booked')

$detail = Invoke-WebRequest "$BaseUrl/patient/appointments/$apptId" -WebSession $pat -UseBasicParsing
Check 'appointment detail shows join state and actions' ($detail.Content -match 'Video consultation' -and $detail.Content -match 'Cancel appointment')

Write-Host "`n== Authorization ==" -ForegroundColor Cyan
Check 'patient cannot open /doctor' ((Status (Try-Get $pat '/doctor')) -eq 403)
Check 'patient cannot open /admin' ((Status (Try-Get $pat '/admin')) -eq 403)
$pat2 = New-Object Microsoft.PowerShell.Commands.WebRequestSession
Login $pat2 '/login' 'arjun@doctorapp.test' | Out-Null
Check "other patient gets 404 for someone else's appointment" ((Status (Try-Get $pat2 "/patient/appointments/$apptId")) -eq 404)
Check "other patient cannot reach the video room" ((Status (Try-Get $pat2 "/appointments/$apptId/room")) -eq 404)

Write-Host "`n== API ==" -ForegroundColor Cyan
$tok = Invoke-RestMethod "$BaseUrl/api/v1/auth/login" -Method Post -ContentType 'application/json' -Body (@{ email = 'priya@doctorapp.test'; password = $Password; device_name = 'smoke' } | ConvertTo-Json)
Check 'API login returns token and role' ($tok.user.role -eq 'patient' -and $tok.token)
$h = @{ Authorization = "Bearer $($tok.token)"; Accept = 'application/json' }
$mine = Invoke-RestMethod "$BaseUrl/api/v1/appointments" -Headers $h
Check 'API lists the new appointment' (($mine.data | Where-Object { $_.id -eq [int]$apptId }) -ne $null)
try { Invoke-RestMethod "$BaseUrl/api/v1/doctor/appointments" -Headers $h | Out-Null; Check 'patient token blocked from doctor API' $false } catch { Check 'patient token blocked from doctor API' ($_.Exception.Response.StatusCode.value__ -eq 403) }
try { Invoke-RestMethod "$BaseUrl/api/v1/appointments" | Out-Null; Check 'unauthenticated API call rejected' $false } catch { Check 'unauthenticated API call rejected' ($_.Exception.Response.StatusCode.value__ -eq 401) }
try { Invoke-RestMethod "$BaseUrl/api/v1/appointments/$apptId/join-token" -Method Post -Headers $h | Out-Null; Check 'join token refused outside the window' $false } catch { Check 'join token refused outside the window' (@(403, 503) -contains $_.Exception.Response.StatusCode.value__) }

Write-Host "`n== Doctor ==" -ForegroundColor Cyan
$doc = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$r = Login $doc '/login' 'asha@doctorapp.test'
Check 'doctor signs in to the doctor portal' ($r.Content -match 'Next up|Today')
$sched = Invoke-WebRequest "$BaseUrl/doctor/appointments" -WebSession $doc -UseBasicParsing
Check 'doctor sees the booking (patient name only)' ($sched.Content -match 'Priya Sharma' -and $sched.Content -notmatch 'priya@doctorapp.test')
Check 'availability editor loads' ((Invoke-WebRequest "$BaseUrl/doctor/availability" -WebSession $doc -UseBasicParsing).Content -match 'Working hours')
Check 'doctor cannot open /patient' ((Status (Try-Get $doc '/patient')) -eq 403)

Write-Host "`n== Admin ==" -ForegroundColor Cyan
$adm = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$r = Login $adm '/admin/login' 'admin@doctorapp.test'
Check 'admin signs in' ($r.Content -match 'Overview')
foreach ($p in '/admin/doctors', '/admin/specialties', '/admin/patients', '/admin/appointments', '/admin/payments', '/admin/notifications', '/admin/reports', '/admin/admins', '/admin/settings', '/admin/audit', "/admin/appointments/$apptId") {
    Check "admin page $p" ((Status (Try-Get $adm $p)) -eq 200)
}

Write-Host "`n== Cleanup: patient cancels ==" -ForegroundColor Cyan
$cancelPage = Invoke-WebRequest "$BaseUrl/patient/appointments/$apptId" -WebSession $pat -UseBasicParsing
$c = Invoke-WebRequest "$BaseUrl/patient/appointments/$apptId/cancel" -Method Post -Body @{ _token = (Get-Token $cancelPage.Content); reason = 'Smoke test cleanup' } -WebSession $pat -UseBasicParsing -MaximumRedirection 5
Check 'cancellation succeeds' ($c.Content -match 'has been cancelled')
$after = (Invoke-RestMethod "$BaseUrl/api/v1/doctors/$doctorId/slots?date=$date").data | Where-Object { $_.starts_at -eq $slot.starts_at }
Check 'slot is released after cancellation' ($after.available -eq $true)

Write-Host ''
if ($script:fail -eq 0) { Write-Host 'SMOKE TEST PASSED' -ForegroundColor Green; exit 0 } else { Write-Host "SMOKE TEST FAILED ($script:fail check(s))" -ForegroundColor Red; exit 1 }
