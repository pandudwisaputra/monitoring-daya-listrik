/*
 * ============================================================
 * esp32_monitoring.ino
 * Sistem Monitoring Daya Listrik & Pemutus Daya Otomatis (IoT)
 * Board: ESP32 Dev Module (Arduino IDE)
 *
 * Library yang dibutuhkan:
 *   1. ArduinoJson         (v6.x) – Benoit Blanchon
 *   2. PZEM004Tv30         – olehs
 *   3. LiquidCrystal_I2C  – Frank de Brabander
 *
 * Wiring ringkas (catat pin final di README.md):
 *   PZEM-004T  : TX2(GPIO17) ← RX_PZEM, RX2(GPIO16) → TX_PZEM, 5V, GND
 *   Relay      : GPIO26 via 2N2222 NPN low-side (HIGH = ON, LOW = OFF)
 *   LCD I2C    : SDA=GPIO21, SCL=GPIO22 (16x4)
 *
 * KESELAMATAN: Bagian AC 220V hanya dipasang/dibongkar oleh
 * orang yang paham kelistrikan dalam keadaan MCB mati!
 * ============================================================
 */

// ============================================================
// KONFIGURASI – SESUAIKAN SEBELUM UPLOAD
// ============================================================
const char* WIFI_SSID      = "iPhone Pandu";
const char* WIFI_PASSWORD  = "12345678";

const char* SERVER_URL     = "https://c343-203-190-45-24.ngrok-free.app";  // tanpa trailing slash
const char* DEVICE_ID      = "LOS-01";
const char* API_KEY        = "a3f9c1d2e4b56780f1e2d3c4a5b6c7d8"; // cocok dgn seed.sql

// Pin relay (2N2222 NPN low-side: HIGH = RELAY ON, LOW = RELAY OFF)
const int   RELAY_PIN        = 26;
const bool  RELAY_ACTIVE_LOW = false;

// NTP
const char* NTP_SERVER     = "pool.ntp.org";
const long  GMT_OFFSET_SEC = 25200; // UTC+7

// ============================================================

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <PZEM004Tv30.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <time.h>

// ---- PZEM (UART2) ----
#define PZEM_RX_PIN 16
#define PZEM_TX_PIN 17
PZEM004Tv30 pzem(Serial2, PZEM_RX_PIN, PZEM_TX_PIN);

// ---- LCD 16x4 I2C ----
#define LCD_SDA 21
#define LCD_SCL 22
LiquidCrystal_I2C lcd(0x27, 16, 4);

// ---- State ----
String  relayCommand  = "OFF";
float   lastSetpoint  = 1.30f;
int     sendInterval  = 5;      // detik (dari server)
int     pollInterval  = 2;      // detik (polling /status_relay)
bool    pollConnected = false;  // status koneksi polling terakhir

// Overload lokal: putus bila arus > setpoint selama N pembacaan berturut-turut
const int N_OVERLOAD_LOCAL  = 3;
int       overloadCount     = 0;
bool      localOverload     = false;
bool      serverOverload    = false;
bool      pendingOverloadReport = false;
float     olVoltage = 0, olCurrent = 0, olPower = 0, olEnergy = 0;

// Buffer kecil untuk offline retry (maks 20 entry)
const int BUFFER_MAX = 20;
struct SensorBuffer {
  float v, a, w, e;
  String relayState;
};
SensorBuffer offlineBuf[BUFFER_MAX];
int bufHead = 0, bufCount = 0;

// Waktu
unsigned long lastSendMs  = 0;
unsigned long lastPollMs  = 0;
unsigned long lastDisplayMs = 0;

// ============================================================
void setup() {
  Serial.begin(115200);

  // Pin relay – default AMAN (beban putus saat boot)
  digitalWrite(RELAY_PIN, RELAY_ACTIVE_LOW ? HIGH : LOW);
  pinMode(RELAY_PIN, OUTPUT);
  setRelay(false); // relay OFF saat startup

  // LCD
  Wire.begin(LCD_SDA, LCD_SCL);
  lcd.init();
  lcd.backlight();
  lcdSplash();

  // WiFi
  WiFi.mode(WIFI_STA);
  connectWifi();

  // NTP
  configTime(GMT_OFFSET_SEC, 0, NTP_SERVER);

  // PZEM UART2
  Serial2.begin(9600, SERIAL_8N1, PZEM_RX_PIN, PZEM_TX_PIN);
  delay(500);

  Serial.println("[OK] Setup selesai");
}

// ============================================================
void loop() {
  unsigned long now = millis();

  // ---- Reconnect WiFi ----
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[WiFi] Koneksi terputus, reconnect...");
    connectWifi();
  }

  // ---- Baca PZEM ----
  float voltage = pzem.voltage();
  float current = pzem.current();
  float power   = pzem.power();
  float energy  = pzem.energy();

  // Validasi NaN
  bool validData = !isnan(voltage) && !isnan(current) && !isnan(power) && !isnan(energy)
                   && voltage > 0;

  // ---- Proteksi overload LOKAL (tidak menunggu server) ----
  if (validData) {
    if (current > lastSetpoint) {
      overloadCount++;
      if (overloadCount >= N_OVERLOAD_LOCAL && !localOverload && !serverOverload) {
        localOverload         = true;
        pendingOverloadReport = true;
        olVoltage             = voltage;
        olCurrent             = current;
        olPower               = power;
        olEnergy              = energy;
        relayCommand          = "OFF";
        setRelay(false); // PUTUS segera demi keamanan
        Serial.printf("[OVERLOAD LOKAL] Arus %.3f A > setpoint %.2f A, relay dimatikan & lapor ke server...\n",
                      current, lastSetpoint);
        // Segera kirim laporan overload + data puncak ke server agar latch, tombol Reset, & Telegram aktif
        lastSendMs = now;
        sendToServer(olVoltage, olCurrent, olPower, olEnergy, true, true);
      }
    } else {
      overloadCount = 0;
    }
  }

  // ---- Kirim data ke server (setiap sendInterval detik) ----
  if (now - lastSendMs >= (unsigned long)sendInterval * 1000) {
    lastSendMs = now;
    if (pendingOverloadReport) {
      // Ulangi laporan overload dengan nilai puncak sampai server mengonfirmasi
      sendToServer(olVoltage, olCurrent, olPower, olEnergy, true, true);
    } else if (validData) {
      if (sendToServer(voltage, current, power, energy, true, false) && bufCount > 0) {
        retryBuffer();
      }
    } else {
      Serial.printf("[PZEM] Data tidak valid (V=%.1f A=%.3f W=%.1f E=%.3f), cek AC 220V & TX->GPIO%d RX->GPIO%d\n",
                    voltage, current, power, energy, PZEM_RX_PIN, PZEM_TX_PIN);
    }
  }

  // ---- Polling status relay (setiap pollInterval detik) ----
  if (now - lastPollMs >= (unsigned long)pollInterval * 1000) {
    lastPollMs = now;
    pollRelayStatus();
  }

  // ---- Update LCD (setiap 1 detik) ----
  if (now - lastDisplayMs >= 1000) {
    lastDisplayMs = now;
    updateLcd(voltage, current, power, energy);
  }

  delay(100);
}

// ============================================================
// HELPER HTTP / HTTPS (mendukung ngrok HTTPS maupun HTTP lokal)
// ============================================================
bool beginHttpRequest(HTTPClient &http, WiFiClient &plainClient, WiFiClientSecure &secureClient, const String &url) {
  if (url.startsWith("https://")) {
    secureClient.setInsecure(); // lewati verifikasi sertifikat CA untuk ngrok/HTTPS
    return http.begin(secureClient, url);
  }
  return http.begin(plainClient, url);
}

// ============================================================
// KIRIM DATA KE SERVER
// ============================================================
bool sendToServer(float v, float a, float w, float e, bool allowRetry, bool isOverloadEvent) {
  if (WiFi.status() != WL_CONNECTED) {
    if (allowRetry && !isOverloadEvent) {
      bufferData(v, a, w, e, digitalRead(RELAY_PIN) == (RELAY_ACTIVE_LOW ? LOW : HIGH) ? "ON" : "OFF");
    }
    return false;
  }

  WiFiClient plainClient;
  WiFiClientSecure secureClient;
  HTTPClient http;
  String url = String(SERVER_URL) + "/api/kirim_data.php";

  String currentRelayState = digitalRead(RELAY_PIN) == (RELAY_ACTIVE_LOW ? LOW : HIGH) ? "ON" : "OFF";

  // Bangun JSON
  StaticJsonDocument<256> doc;
  doc["device_id"] = DEVICE_ID;
  doc["tegangan"]  = v;
  doc["arus"]      = a;
  doc["daya"]      = w;
  doc["energi"]    = e;
  doc["relay"]     = currentRelayState;
  if (isOverloadEvent) {
    doc["overload"] = true;
  }

  String payload;
  serializeJson(doc, payload);

  if (!beginHttpRequest(http, plainClient, secureClient, url)) {
    Serial.println("[SERVER] Gagal inisialisasi koneksi HTTP/HTTPS");
    return false;
  }
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-API-Key", API_KEY);
  http.addHeader("ngrok-skip-browser-warning", "true");
  http.setTimeout(8000);

  int code = http.POST(payload);
  bool ok = false;

  if (code == 200) {
    String resp = http.getString();
    StaticJsonDocument<256> res;
    DeserializationError err = deserializeJson(res, resp);
    if (!err && res["ok"].as<bool>()) {
      ok = true;
      String cmd = res["relay"].as<String>();
      cmd.toUpperCase();
      lastSetpoint   = res["setpoint"].as<float>();
      sendInterval   = res["interval"].as<int>();
      bool srvOl     = res["overload_latched"] | false;
      serverOverload = srvOl;

      if (isOverloadEvent) {
        pendingOverloadReport = false;
        localOverload         = false;
        overloadCount         = 0;
      } else if (!pendingOverloadReport && !srvOl) {
        localOverload = false;
      }

      // Terapkan perintah relay
      if (cmd == "OFF" || localOverload || serverOverload) {
        setRelay(false);
        relayCommand = "OFF";
      } else if (cmd == "ON") {
        setRelay(true);
        relayCommand = "ON";
      }

      Serial.printf("[SERVER] OK | V=%.1f A=%.3f W=%.1f | relay=%s ol=%d setpoint=%.2f interval=%d\n",
                    v, a, w, relayCommand.c_str(), (int)serverOverload, lastSetpoint, sendInterval);
    } else {
      Serial.printf("[SERVER] Respons bukan JSON valid: %s\n", resp.substring(0, 120).c_str());
    }
  } else {
    Serial.printf("[SERVER] Gagal POST, kode: %d (%s)\n", code, http.errorToString(code).c_str());
    if (allowRetry && !isOverloadEvent) {
      bufferData(v, a, w, e, currentRelayState);
    }
  }

  http.end();
  return ok;
}

// ============================================================
// POLLING STATUS RELAY
// ============================================================
void pollRelayStatus() {
  if (WiFi.status() != WL_CONNECTED) return;

  WiFiClient plainClient;
  WiFiClientSecure secureClient;
  HTTPClient http;
  String url = String(SERVER_URL) + "/api/status_relay.php?device_id=" + String(DEVICE_ID);

  if (!beginHttpRequest(http, plainClient, secureClient, url)) {
    Serial.println("[POLL] Gagal inisialisasi koneksi HTTP/HTTPS");
    return;
  }
  http.addHeader("X-API-Key", API_KEY);
  http.addHeader("ngrok-skip-browser-warning", "true");
  http.setTimeout(8000);

  int code = http.GET();
  if (code == 200) {
    String resp = http.getString();
    StaticJsonDocument<256> res;
    DeserializationError err = deserializeJson(res, resp);
    if (!err && res["ok"].as<bool>()) {
      String cmd = res["relay"].as<String>();
      cmd.toUpperCase();
      if (res.containsKey("setpoint")) {
        lastSetpoint = res["setpoint"].as<float>();
      }
      bool srvOl = res["overload_latched"] | false;
      if (!pendingOverloadReport) {
        serverOverload = srvOl;
        if (!srvOl) {
          localOverload = false;
        }
      }

      String effectiveCmd = (cmd == "OFF" || localOverload || serverOverload) ? "OFF" : "ON";
      bool changed = (effectiveCmd != relayCommand);
      setRelay(effectiveCmd == "ON");
      relayCommand = effectiveCmd;

      if (!pollConnected || changed) {
        pollConnected = true;
        Serial.printf("[POLL] Terhubung ke server | relay=%s ol=%d setpoint=%.2f\n",
                      relayCommand.c_str(), (int)(localOverload || serverOverload), lastSetpoint);
      }
    } else {
      pollConnected = false;
      Serial.printf("[POLL] Respons bukan JSON valid: %s\n", resp.substring(0, 120).c_str());
    }
  } else {
    pollConnected = false;
    Serial.printf("[POLL] Gagal GET, kode: %d (%s) | URL: %s\n",
                  code, http.errorToString(code).c_str(), url.c_str());
  }
  http.end();
}

// ============================================================
// RELAY CONTROL
// ============================================================
void setRelay(bool on) {
  if (RELAY_ACTIVE_LOW) {
    digitalWrite(RELAY_PIN, on ? LOW : HIGH);
  } else {
    digitalWrite(RELAY_PIN, on ? HIGH : LOW);
  }
}

// ============================================================
// OFFLINE BUFFER
// ============================================================
void bufferData(float v, float a, float w, float e, String relayState) {
  if (bufCount >= BUFFER_MAX) {
    // Buffer penuh, buang yang tertua
    bufHead = (bufHead + 1) % BUFFER_MAX;
    bufCount--;
  }
  int idx = (bufHead + bufCount) % BUFFER_MAX;
  offlineBuf[idx] = {v, a, w, e, relayState};
  bufCount++;
}

void retryBuffer() {
  while (bufCount > 0 && WiFi.status() == WL_CONNECTED) {
    SensorBuffer &b = offlineBuf[bufHead];
    if (!sendToServer(b.v, b.a, b.w, b.e, false, false)) {
      break; // hentikan retry jika server masih gagal
    }
    bufHead = (bufHead + 1) % BUFFER_MAX;
    bufCount--;
    delay(200);
  }
}

// ============================================================
// WiFi CONNECT
// ============================================================
void connectWifi() {
  WiFi.disconnect(true, false);
  delay(100);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("[WiFi] Menghubungkan");
  int attempts = 0;
  while (WiFi.status() != WL_CONNECTED && attempts < 30) {
    delay(500);
    Serial.print(".");
    attempts++;
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\n[WiFi] Terhubung: " + WiFi.localIP().toString());
  } else {
    Serial.println("\n[WiFi] Gagal terhubung, melanjutkan offline...");
  }
}

// ============================================================
// LCD
// ============================================================
void lcdSplash() {
  lcd.clear();
  lcd.setCursor(0, 0); lcd.print("Monitoring Daya");
  lcd.setCursor(2, 1); lcd.print("Listrik IoT");
  lcd.setCursor(3, 2); lcd.print("Loading...");
  lcd.setCursor(3, 3); lcd.print("Relay: OFF");
  delay(2000);
  lcd.clear();
}

void updateLcd(float v, float a, float w, float e) {
  String relayStr = (relayCommand == "ON") ? "ON " : "OFF";

  lcd.setCursor(0, 0);
  lcd.printf("V:%-5.1f A:%-6.3f", isnan(v) ? 0.0f : v, isnan(a) ? 0.0f : a);

  lcd.setCursor(0, 1);
  lcd.printf("W:%-6.1fW       ", isnan(w) ? 0.0f : w);

  lcd.setCursor(0, 2);
  lcd.printf("kWh:%-12.3f", isnan(e) ? 0.0f : e);

  lcd.setCursor(0, 3);
  lcd.printf("Relay:%-3s %-6s", relayStr.c_str(), (localOverload || serverOverload) ? "[OL]" : "");
}
