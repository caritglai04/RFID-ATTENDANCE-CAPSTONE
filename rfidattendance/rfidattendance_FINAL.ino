#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClient.h>
#include <SPI.h>
#include <MFRC522.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <ArduinoJson.h>
#include <LittleFS.h>
#include <time.h>

// WiFi Configuration
const char* WIFI_SSID     = "AEhotspot";
const char* WIFI_PASSWORD = "aeonly09";

// Server Configuration
const char* SERVER_HOST  = "http://172.20.10.3";
const char* API_ENDPOINT = "/rfid_v2/web/api/scan.php";
const char* API_KEY      = "rfid2024secretkey";

// Set this per device (e.g., "ROOM_101", "LAB_A").
const char* DEVICE_LOCATION = "ROOM_102";

#define RFID_SS_PIN   D4
#define RFID_RST_PIN  D3
#define BUZZER_PIN    D0  

MFRC522 rfid(RFID_SS_PIN, RFID_RST_PIN);
LiquidCrystal_I2C lcd(0x27, 16, 2);

String lastUID         = "";
unsigned long lastScan = 0;
const unsigned long DEBOUNCE_MS = 3000;

bool wifiConnected     = false;
bool internetAvailable = false;
unsigned long lastWifiTry = 0;
const unsigned long WIFI_RETRY_MS = 15000; 

unsigned long lastInternetCheck = 0;
const unsigned long INTERNET_CHECK_MS = 30000; // Increased to 30s to reduce lag

// --- UI Non-Blocking Timers ---
unsigned long uiTimeout = 0;
bool uiNeedsReset = false;

// --- Queue Sync Timers ---
unsigned long lastQueueSync = 0;
const unsigned long QUEUE_SYNC_INTERVAL_MS = 2000; // Sync 1 item every 2 seconds

static const char* QUEUE_PATH = "/scan_queue.txt";
static const size_t MAX_QUEUE_LINES = 200;

// Function Declarations
void queueScan(const String& uid, unsigned long epochSec);
void syncOneQueuedScan();
int sendScanOnline(const String& uid, unsigned long epochSec, const String& deviceId, String& responseOut);
bool checkInternetConnection();
void showIdleScreen();
void setTempMessage(String line1, String line2, unsigned long durationMs);
static String getDeviceId();
static unsigned long getEpochSeconds();
static void syncTimeIfNeeded();

byte checkMark[8] = {
  0b00000, 0b00001, 0b00011, 0b10110,
  0b11100, 0b01000, 0b00000, 0b00000
};
byte crossMark[8] = {
  0b00000, 0b10001, 0b01010, 0b00100,
  0b01010, 0b10001, 0b00000, 0b00000
};

void setup() {
  Serial.begin(115200);
  delay(100);

  if (!LittleFS.begin()) {
    Serial.println("[FS] LittleFS mount failed.");
  } else {
    Serial.println("[FS] LittleFS mounted.");
  }

  pinMode(BUZZER_PIN, OUTPUT);
  digitalWrite(BUZZER_PIN, HIGH); 

  Wire.begin(D2, D1);
  lcd.init();
  lcd.backlight();
  lcd.createChar(0, checkMark);
  lcd.createChar(1, crossMark);

  lcdPrint("RFID Attendance", "  System v1.0");
  delay(2000);

  SPI.begin();
  rfid.PCD_Init();
  rfid.PCD_SetAntennaGain(rfid.RxGain_max);

  Serial.println("[INFO] RC522 RFID Reader initialized.");
  
  connectWiFi();
  if (WiFi.status() == WL_CONNECTED) {
    syncTimeIfNeeded();
  }

  showIdleScreen();
  Serial.println("[INFO] System ready. Waiting for card...");
}

void loop() {
  unsigned long now = millis();

  // --- Non-blocking UI reset ---
  if (uiNeedsReset && now >= uiTimeout) {
    showIdleScreen();
    uiNeedsReset = false;
  }

  // --- WiFi & Internet Checking ---
  if (WiFi.status() != WL_CONNECTED) {
    wifiConnected = false;
    internetAvailable = false;
    if (now - lastWifiTry >= WIFI_RETRY_MS) {
      lastWifiTry = now;
      lcdPrint("WiFi Lost...", "Retrying...");
      connectWiFi();
      if (WiFi.status() == WL_CONNECTED) {
        syncTimeIfNeeded();
      }
      showIdleScreen();
    }
  } else if (now - lastInternetCheck >= INTERNET_CHECK_MS) {
    lastInternetCheck = now;
    internetAvailable = checkInternetConnection();
  }

  // --- Background Queue Sync ---
  if (WiFi.status() == WL_CONNECTED && now - lastQueueSync >= QUEUE_SYNC_INTERVAL_MS) {
    lastQueueSync = now;
    syncOneQueuedScan(); // Process exactly one item to avoid freezing
  }

  // --- Wait for RFID card ---
  if (!rfid.PICC_IsNewCardPresent()) return;
  if (!rfid.PICC_ReadCardSerial()) return;

  // Read UID
  String uid = getUID();
  
  // Debounce
  if (uid == lastUID && (now - lastScan) < DEBOUNCE_MS) {
    rfid.PICC_HaltA();
    rfid.PCD_StopCrypto1();
    return;
  }

  lastUID  = uid;
  lastScan = now;

  Serial.print("[SCAN] UID: ");
  Serial.println(uid);

  processRFID(uid);

  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();
}

String getUID() {
  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
    if (i < rfid.uid.size - 1) uid += ":";
  }
  uid.toUpperCase();
  return uid;
}

void processRFID(String uid) {
  lcdPrint("Processing...", "Please wait...");

  const unsigned long epochSec = getEpochSeconds(); 

  // Offline-first: if not connected, queue locally.
  if (WiFi.status() != WL_CONNECTED) {
    queueScan(uid, epochSec);
    buzzerDouble();
    setTempMessage("Offline Saved", uid.substring(0, 16), 2000);
    return;
  }

  String response = "";
  int httpCode = sendScanOnline(uid, epochSec, getDeviceId(), response);

  if (httpCode > 0) {
    if (response.length() > 0 && response.indexOf("{") >= 0) {
      parseServerResponse(response);
    } else {
      buzzerError();
      setTempMessage("Server Error", ("HTTP " + String(httpCode)).substring(0, 16), 2000);
    }
  } else {
    Serial.print("[HTTP] Transport error code: ");
    Serial.println(httpCode);
    queueScan(uid, epochSec);
    buzzerDouble();
    setTempMessage("Offline Saved", uid.substring(0, 16), 2000);
  }
}

// Unified function for live scans AND queued scans
int sendScanOnline(const String& uid, unsigned long epochSec, const String& deviceId, String& responseOut) {
  WiFiClient client;
  HTTPClient http;

  String url = String(SERVER_HOST) + String(API_ENDPOINT);
  String payload = "{\"uid\":\"" + uid + "\",\"api_key\":\"" + String(API_KEY) + "\"";
  payload += ",\"device_id\":\"" + deviceId + "\"";
  if (epochSec > 0) {
    payload += ",\"scanned_at\":" + String(epochSec);
  }
  payload += "}";

  http.begin(client, url);
  http.addHeader("Content-Type", "application/json");
  http.setTimeout(3000); // Reduced from 15000 to prevent long freezes

  int httpCode = http.POST(payload);
  if (httpCode > 0) {
    responseOut = http.getString();
  }
  http.end();

  return httpCode;
}

void parseServerResponse(String json) {
  if (json.indexOf("<!DOCTYPE") >= 0 || json.indexOf("Parse error") >= 0 || json.indexOf("<b>Fatal") >= 0) {
    buzzerError();
    setTempMessage("PHP Error!", "Check Server", 3000);
    return;
  }

  StaticJsonDocument<512> doc;
  DeserializationError err = deserializeJson(doc, json);

  if (err) {
    buzzerError();
    setTempMessage("Parse Error!", "Try Again", 2000);
    return;
  }

  const char* status  = doc["status"]             | "error";
  const char* message = doc["message"]            | "Unknown error";
  const char* name    = doc["name"]               | "";
  const char* attStat = doc["attendance_status"]  | "";
  const char* facultyStatus = doc["faculty_status"] | "";
  const char* subjectCode   = doc["subject_code"]   | "";
  const char* sectionName   = doc["section"]        | doc["section_name"] | "";

  String nameStr = String(name);
  if (nameStr.length() > 16) nameStr = nameStr.substring(0, 16);

  if (strcmp(status, "success") == 0) {
    String classLine = String(subjectCode);
    if (String(sectionName).length() > 0) {
      if (classLine.length() > 0) classLine += " ";
      classLine += String(sectionName);
    }
    
    // Quick visual transition to show class detection without long blocks
    lcdPrint("Welcome!", nameStr);
    delay(400); 
    
    if (classLine.length() > 0) {
      lcdPrint(nameStr, classLine.substring(0, 16));
      delay(400);
    }
    
    buzzerSuccess();
    setTempMessage(nameStr, String(attStat), 2000); // Non-blocking exit

} else if (strcmp(status, "faculty_card") == 0) {
    // 1. Grab the actual message sent by scan.php
    String serverMsg = String(message);
    
    // 2. Show the Professor's name and the Tap-In/Tap-Out status
    lcdPrint(nameStr, serverMsg.substring(0, 16));
    delay(800);
    
    // 3. Sound the success buzzer
    buzzerSuccess();
    
    // 4. Optionally show their subject code or schedule status right after
    String secondLine = (strcmp(facultyStatus, "on_schedule") == 0) ? String(subjectCode) : "Off Schedule";
    if (secondLine.length() == 0) secondLine = "On Schedule";
    
    setTempMessage("Status:", secondLine.substring(0, 16), 2000);

  } else if (strcmp(status, "already_logged") == 0) {
    buzzerDouble();
    setTempMessage("Already Logged!", nameStr, 3000);

  } else if (strcmp(status, "not_registered") == 0) {
    buzzerError();
    setTempMessage("Card Not", "Registered!", 3000);

  } else if (strcmp(status, "no_schedule") == 0) {
    buzzerDouble();
    setTempMessage("No Class", "Scheduled Now", 3000);

  } else {
    buzzerError();
    setTempMessage("Error!", String(message).substring(0, 16), 3000);
  }
}

void connectWiFi() {
  lcdPrint("Connecting WiFi", String(WIFI_SSID).substring(0, 16));
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int attempts = 0;
  while (WiFi.status() != WL_CONNECTED && attempts < 8) {
    delay(500);
    attempts++;
  }

  if (WiFi.status() == WL_CONNECTED) {
    wifiConnected = true;
    internetAvailable = checkInternetConnection();
    lastInternetCheck = millis();
    lcdPrint("WiFi Connected!", WiFi.localIP().toString());
    delay(1500);
  } else {
    internetAvailable = false;
    lcdPrint("WiFi Failed!", "Check Settings");
    delay(2000);
  }
}

bool checkInternetConnection() {
  if (WiFi.status() != WL_CONNECTED) return false;

  WiFiClient client;
  HTTPClient http;
  http.begin(client, String(SERVER_HOST) + "/");
  http.setTimeout(1500); // Reduced timeout
  int code = http.GET();
  http.end();

  return (code > 0);
}

void showIdleScreen() {
  String mode = internetAvailable ? "Online " : "Offline";
  String dev = String(DEVICE_LOCATION);
  if (dev.length() > 10) dev = dev.substring(0, 10);
  lcdPrint("Scan Your Card", (mode + " " + dev).substring(0, 16));
}

void setTempMessage(String line1, String line2, unsigned long durationMs) {
  lcdPrint(line1, line2);
  uiTimeout = millis() + durationMs;
  uiNeedsReset = true;
}

void lcdPrint(String line1, String line2) {
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print(line1);
  lcd.setCursor(0, 1);
  lcd.print(line2);
}

static void syncTimeIfNeeded() {
  setenv("TZ", "PST-8", 1);
  tzset();
  configTime(0, 0, "pool.ntp.org", "time.nist.gov");
  unsigned long start = millis();
  while (millis() - start < 1500) {
    time_t now = time(nullptr);
    if (now > 1700000000) return;
    delay(50);
  }
}

static unsigned long getEpochSeconds() {
  time_t now = time(nullptr);
  if (now > 1700000000) return (unsigned long)now;
  return 0;
}

// --- Queue Helper Functions ---
static String extractUidFromQueueLine(const String& lineRaw) {
  String line = lineRaw; line.trim();
  int sep = line.indexOf('|');
  return (sep < 0) ? line : line.substring(0, sep);
}

static String extractDeviceFromQueueLine(const String& lineRaw) {
  String line = lineRaw; line.trim();
  int first = line.indexOf('|');
  if (first < 0) return "";
  int second = line.indexOf('|', first + 1);
  if (second < 0) return "";
  String dev = line.substring(second + 1);
  dev.trim();
  return dev;
}

static unsigned long extractEpochFromQueueLine(const String& lineRaw) {
  String line = lineRaw; line.trim();
  int sep = line.indexOf('|');
  if (sep < 0) return 0;
  String ts = line.substring(sep + 1); ts.trim();
  return (unsigned long)ts.toInt();
}

void queueScan(const String& uid, unsigned long epochSec) {
  if (!LittleFS.begin()) return;
  String queueLine = uid + "|" + String(epochSec) + "|" + getDeviceId();
  File f = LittleFS.open(QUEUE_PATH, "a");
  if (f) {
    f.println(queueLine);
    f.close();
  }
}

// Background async sync (Processes ONLY 1 item at a time)
void syncOneQueuedScan() {
  if (!LittleFS.exists(QUEUE_PATH)) return;

  File f = LittleFS.open(QUEUE_PATH, "r");
  if (!f) return;

  String firstLine = f.readStringUntil('\n');
  firstLine.trim();

  if (firstLine.length() == 0) {
    f.close();
    LittleFS.remove(QUEUE_PATH);
    return;
  }

  // Save the rest of the queue to a temp file
  File out = LittleFS.open("/scan_queue.tmp", "w");
  bool hasMore = false;
  while (f.available()) {
    String line = f.readStringUntil('\n');
    line.trim();
    if (line.length() > 0) {
      out.println(line);
      hasMore = true;
    }
  }
  f.close();
  out.close();

  // Try sending the first item
  String uid = extractUidFromQueueLine(firstLine);
  unsigned long epochSec = extractEpochFromQueueLine(firstLine);
  String queuedDev = extractDeviceFromQueueLine(firstLine);
  if (queuedDev.length() == 0) queuedDev = getDeviceId();

  String response = "";
  int httpCode = sendScanOnline(uid, epochSec, queuedDev, response);
  bool success = (httpCode > 0 && response.indexOf("{") >= 0);

  if (success) {
    // Success! Swap temp file to become the new queue
    LittleFS.remove(QUEUE_PATH);
    if (hasMore) {
      LittleFS.rename("/scan_queue.tmp", QUEUE_PATH);
    } else {
      LittleFS.remove("/scan_queue.tmp");
    }
    Serial.println("[SYNC] Background sync successful for: " + uid);
  } else {
    // Failure! Keep original queue, delete temp file
    LittleFS.remove("/scan_queue.tmp");
    Serial.println("[SYNC] Background sync failed. Will retry later.");
  }
}

static String getDeviceId() {
  return String(DEVICE_LOCATION);
}

// --- Sped-up Buzzer Functions ---
void buzzerSuccess() {
  digitalWrite(BUZZER_PIN, LOW);  delay(100);
  digitalWrite(BUZZER_PIN, HIGH); delay(50);
  digitalWrite(BUZZER_PIN, LOW);  delay(100);
  digitalWrite(BUZZER_PIN, HIGH);
}

void buzzerDouble() {
  digitalWrite(BUZZER_PIN, LOW);  delay(200);
  digitalWrite(BUZZER_PIN, HIGH); delay(100);
  digitalWrite(BUZZER_PIN, LOW);  delay(100);
  digitalWrite(BUZZER_PIN, HIGH);
}

void buzzerError() {
  digitalWrite(BUZZER_PIN, LOW);  delay(400);
  digitalWrite(BUZZER_PIN, HIGH); 
}