param(
    [string]$BaseUrl = 'http://127.0.0.1:8000',
    [switch]$Corriges
)
$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
function Test-Route($Path, $Expected, $Method = 'GET') {
    $status = & curl.exe --silent --show-error --output NUL --write-out '%{http_code}' --request $Method "$BaseUrl$Path"
    if ($LASTEXITCODE -ne 0 -or $status -ne [string]$Expected) {
        throw "$Method $Path : attendu $Expected, obtenu $status"
    }
    Write-Host "OK $Method $Path : $status"
}
Test-Route '/offers' 200
Test-Route '/offers/42' 200
Test-Route '/offers/99' 404
Test-Route '/offers/abc' 404
Test-Route '/offers' 405 'POST'
Test-Route '/api/offers' 200
Test-Route '/api/offers?city=Rabat' 200
Test-Route '/api/offers?city=Tunis' 200
Test-Route '/jobs' 302
Test-Route '/offer-link' 200
$offers = @((& curl.exe --silent --show-error "$BaseUrl/api/offers?city=Rabat") | ConvertFrom-Json)
if ($LASTEXITCODE -ne 0 -or $offers.Count -ne 1 -or $offers[0].id -ne 42) { throw 'Filtre Rabat incorrect' }
if ($Corriges) {
    Test-Route '/health' 200
    Test-Route '/offers/43' 200
    Test-Route '/offers/latest' 302
}
else { Test-Route '/offers/43' 404 }
