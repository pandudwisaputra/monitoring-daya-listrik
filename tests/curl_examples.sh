#!/usr/bin/env bash
# ============================================================
# tests/curl_examples.sh – Contoh Pengujian Manual cURL (Bash)
# ============================================================

BASE_URL="http://127.0.0.1:8000"
API_KEY="a1b2c3d4e5f60718293a4b5c6d7e8f90"

echo "1. Test Sukses Kirim Data (Normal)"
curl -X POST "$BASE_URL/api/kirim_data.php" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: $API_KEY" \
  -d '{"device_id":"LOS-01","tegangan":220.5,"arus":0.82,"daya":180.8,"energi":10.5,"relay":"ON"}'

echo -e "\n\n2. Test Kirim Data Overload (> 1.3 A)"
curl -X POST "$BASE_URL/api/kirim_data.php" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: $API_KEY" \
  -d '{"device_id":"LOS-01","tegangan":219.0,"arus":1.55,"daya":339.4,"energi":10.51,"relay":"ON"}'

echo -e "\n\n3. Test API Key Salah (Harus 401 Unauthorized)"
curl -X POST "$BASE_URL/api/kirim_data.php" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: key_salah_123" \
  -d '{"device_id":"LOS-01","tegangan":220.0,"arus":0.5,"daya":110.0,"energi":1.0,"relay":"ON"}'

echo -e "\n\n4. Test Data Out of Range (Harus 422)"
curl -X POST "$BASE_URL/api/kirim_data.php" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: $API_KEY" \
  -d '{"device_id":"LOS-01","tegangan":350.0,"arus":0.5,"daya":110.0,"energi":1.0,"relay":"ON"}'

echo -e "\n\n5. Polling Status Relay (GET)"
curl -X GET "$BASE_URL/api/status_relay.php?device_id=LOS-01" \
  -H "X-API-Key: $API_KEY"
echo ""
