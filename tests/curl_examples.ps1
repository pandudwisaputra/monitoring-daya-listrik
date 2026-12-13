# ============================================================
# tests/curl_examples.ps1 – Contoh Pengujian Manual cURL (PowerShell)
# ============================================================

$BASE_URL = "http://127.0.0.1:8000"
$API_KEY  = "a1b2c3d4e5f60718293a4b5c6d7e8f90" # Ganti dengan API key Los 1 dari seed.sql

Write-Host "1. Test Sukses Kirim Data (Normal)" -ForegroundColor Cyan
curl.exe -X POST "$BASE_URL/api/kirim_data.php" `
  -H "Content-Type: application/json" `
  -H "X-API-Key: $API_KEY" `
  -d '{"device_id":"LOS-01","tegangan":220.5,"arus":0.82,"daya":180.8,"energi":10.5,"relay":"ON"}'

Write-Host "`n2. Test Kirim Data Overload (> 1.3 A)" -ForegroundColor Cyan
curl.exe -X POST "$BASE_URL/api/kirim_data.php" `
  -H "Content-Type: application/json" `
  -H "X-API-Key: $API_KEY" `
  -d '{"device_id":"LOS-01","tegangan":219.0,"arus":1.55,"daya":339.4,"energi":10.51,"relay":"ON"}'

Write-Host "`n3. Test API Key Salah (Harus 401 Unauthorized)" -ForegroundColor Cyan
curl.exe -X POST "$BASE_URL/api/kirim_data.php" `
  -H "Content-Type: application/json" `
  -H "X-API-Key: key_salah_123" `
  -d '{"device_id":"LOS-01","tegangan":220.0,"arus":0.5,"daya":110.0,"energi":1.0,"relay":"ON"}'

Write-Host "`n4. Test Data Out of Range (Harus 422)" -ForegroundColor Cyan
curl.exe -X POST "$BASE_URL/api/kirim_data.php" `
  -H "Content-Type: application/json" `
  -H "X-API-Key: $API_KEY" `
  -d '{"device_id":"LOS-01","tegangan":350.0,"arus":0.5,"daya":110.0,"energi":1.0,"relay":"ON"}'

Write-Host "`n5. Polling Status Relay (GET)" -ForegroundColor Cyan
curl.exe -X GET "$BASE_URL/api/status_relay.php?device_id=LOS-01" `
  -H "X-API-Key: $API_KEY"
