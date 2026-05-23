<?php
// Waveshare ESP32-S3 Relay-6CH Dashboard
$status = null;
$dataFile = __DIR__ . '/data/status.json';
if (file_exists($dataFile)) {
    $status = json_decode(file_get_contents($dataFile), true);
}

$watt     = $status['WATT']   ?? 0;
$stufe    = $status['STUFE']  ?? 0;
$uptime   = $status['UPTIME'] ?? 0;
$ip       = $status['IP']    ?? null;
$received = $status['_received'] ?? null;

$stufen_watt = [0, 1500, 3000, 4500, 6000, 7500, 9000];
$relays = [];
for ($i = 1; $i <= 6; $i++) {
    $relays[$i] = $status["CH$i"] ?? 0;
}

$uptimeStr = function($s) {
    if ($s < 60) return "{$s}s";
    if ($s < 3600) return floor($s/60) . "min";
    return floor($s/3600) . "h " . floor(($s%3600)/60) . "min";
};

$wattColor = '#28a745';
if ($watt > 4500) $wattColor = '#fd7e14';
if ($watt > 7500) $wattColor = '#dc3545';

// Initiales Heartbeat-State (server-side)
$ageS = $received ? max(0, time() - strtotime($received)) : 9999;
$hbClass = $ageS < 90 ? 'hb-online' : ($ageS < 120 ? 'hb-warn' : 'hb-offline');
$hbLabel = $ageS < 90 ? 'Online' : ($ageS < 120 ? 'Verzögert' : 'Offline');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Heizstab Steuerung</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<style>
body { background: #0d1117; color: #e6edf3; font-family: 'Segoe UI', sans-serif; }
.card { background: #161b22; border: 1px solid #30363d; }
.card-header { background: #21262d; border-bottom: 1px solid #30363d; }
.watt-display { font-size: 4rem; font-weight: 700; letter-spacing: -2px; }
.stufe-btn { min-width: 80px; }
.stufe-btn.active-stufe { box-shadow: 0 0 0 3px #ffffff55; font-weight: 700; }
.relay-dot { width: 18px; height: 18px; border-radius: 50%; display: inline-block; }
.relay-on  { background: #28a745; box-shadow: 0 0 8px #28a74588; }
.relay-off { background: #495057; }
.status-bar { font-size: 0.8rem; color: #8b949e; }
#refresh-bar { height: 3px; background: #1f6feb; transition: width 5s linear; width: 100%; }
.no-data { color: #8b949e; font-size: 0.9rem; }
.sysinfo-label { font-size: 0.78rem; color: #adbac7; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 2px; }
.sysinfo-value { font-size: 1rem; font-weight: 600; color: #e6edf3; }

/* Heartbeat */
.hb-wrap { display:flex; align-items:center; gap:6px; font-size:0.82rem; }
.hb-dot  { width:11px; height:11px; border-radius:50%; flex-shrink:0; }
.hb-online  { background:#28a745; animation: hb-pulse 1.8s ease-in-out infinite; }
.hb-warn    { background:#fd7e14; animation: hb-blink 1s step-end infinite; }
.hb-offline { background:#dc3545; }
@keyframes hb-pulse {
  0%,100% { box-shadow: 0 0 0 0 #28a74555; }
  50%     { box-shadow: 0 0 0 7px #28a74500; }
}
@keyframes hb-blink {
  0%,100% { opacity:1; } 50% { opacity:0.2; }
}

/* Offline-Banner */
#offline-banner {
  display:none; background:#4d1a00; border:1px solid #dc3545;
  border-radius:8px; padding:10px 16px; margin-bottom:12px;
  font-size:0.9rem; align-items:center; gap:10px;
}
#offline-banner.show { display:flex; }
</style>
</head>
<body>
<div style="background:#161b22;border-bottom:1px solid #30363d;padding:6px 16px;font-size:.8rem;color:#8b949e">
  Other devices:
  <a href="https://heissa.de/mr60bha2/" style="color:#58a6ff;margin-left:8px">🫀 MR60BHA2 Vital Radar</a>
</div>
<div class="container py-4" style="max-width:700px">

  <!-- Header -->
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h5 class="mb-0 fw-bold">⚡ Heizstab Steuerung</h5>
      <div class="status-bar">Waveshare ESP32-S3 Relay-6CH</div>
    </div>
    <div class="text-end">
      <!-- Heartbeat -->
      <div class="hb-wrap justify-content-end mb-1">
        <span class="hb-dot <?= $hbClass ?>" id="hb-dot"></span>
        <span id="hb-label"><?= $hbLabel ?></span>
        <span id="hb-age" class="text-muted"><?= $ageS < 9999 ? "(vor {$ageS}s)" : '' ?></span>
      </div>
      <div id="refresh-status" class="status-bar">wird aktualisiert…</div>
      <div id="refresh-bar" style="width:100%"></div>
    </div>
  </div>

  <!-- Offline-Banner -->
  <div id="offline-banner">
    <span style="font-size:1.2rem">⚠️</span>
    <div>
      <strong>ESP32 nicht erreichbar</strong> —
      Kein MQTT-Signal seit <span id="banner-age"></span>.
      Bridge läuft? <code>ssh pi@192.168.178.218 "sudo systemctl status waveshare-bridge"</code>
    </div>
  </div>

  <!-- Watt-Anzeige -->
  <div class="card mb-3">
    <div class="card-body text-center py-4">
      <div class="watt-display" id="watt-display" style="color:<?= $wattColor ?>">
        <?= number_format($watt, 0, ',', '.') ?> W
      </div>
      <div class="text-muted mt-1">Heizleistung — Stufe <span id="stufe-display"><?= $stufe ?></span> / 6</div>
      <?php if (!$status): ?>
        <div class="no-data mt-2">Keine Daten — Bridge noch nicht verbunden</div>
      <?php endif ?>
    </div>
  </div>

  <!-- Stufe Buttons -->
  <div class="card mb-3">
    <div class="card-header fw-semibold">Leistungsstufe wählen</div>
    <div class="card-body">
      <div class="d-flex flex-wrap gap-2 justify-content-center">
        <?php foreach ($stufen_watt as $s => $w): ?>
        <button class="btn stufe-btn <?= $s === $stufe ? 'btn-primary active-stufe' : 'btn-outline-secondary' ?>"
                id="btn-stufe-<?= $s ?>"
                onclick="setStufe(<?= $s ?>)">
          <div class="fw-bold">Stufe <?= $s ?></div>
          <div style="font-size:0.75rem"><?= $w > 0 ? number_format($w, 0, ',', '.') . ' W' : 'Aus' ?></div>
        </button>
        <?php endforeach ?>
      </div>
    </div>
  </div>

  <!-- Relais Status -->
  <div class="card mb-3">
    <div class="card-header fw-semibold">Relais Status</div>
    <div class="card-body">
      <div class="row g-2" id="relay-grid">
        <?php for ($i = 1; $i <= 6; $i++):
          $on = $relays[$i];
          $w  = $stufen_watt[$i] - $stufen_watt[$i-1];
        ?>
        <div class="col-4 col-md-2" id="relay-col-<?= $i ?>">
          <div class="p-2 rounded text-center" style="background:#0d1117; border: 1px solid <?= $on ? '#28a745' : '#30363d' ?>">
            <span class="relay-dot <?= $on ? 'relay-on' : 'relay-off' ?>"></span>
            <div class="mt-1 fw-bold" style="font-size:0.9rem">CH<?= $i ?></div>
            <div style="font-size:0.7rem; color:#8b949e">+<?= $w ?>W</div>
          </div>
        </div>
        <?php endfor ?>
      </div>
    </div>
  </div>

  <!-- System Info -->
  <div class="card mb-3">
    <div class="card-body">
      <div class="row text-center">
        <div class="col">
          <div class="sysinfo-label">Uptime</div>
          <div id="uptime-display" class="sysinfo-value"><?= $status ? $uptimeStr($uptime) : '—' ?></div>
        </div>
        <div class="col">
          <div class="sysinfo-label">Status-Bitmaske</div>
          <div id="status-word" class="sysinfo-value"><?= $status ? sprintf('%06b', $status['STATUS'] ?? 0) : '—' ?></div>
        </div>
        <div class="col">
          <div class="sysinfo-label">Letztes Signal</div>
          <div id="last-update" class="sysinfo-value" style="font-size:0.85rem">
            <?= $received ? date('H:i:s', strtotime($received)) : '—' ?>
          </div>
        </div>
        <div class="col">
          <div class="sysinfo-label">IP-Adresse</div>
          <div id="ip-display" class="sysinfo-value" style="font-size:0.85rem"><?= $ip ?? '—' ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Steuer-Log -->
  <div class="card">
    <div class="card-header fw-semibold d-flex justify-content-between">
      <span>Steuerbefehle</span>
      <button class="btn btn-sm btn-outline-danger" onclick="clearLog()">Log löschen</button>
    </div>
    <div class="card-body p-2">
      <div id="cmd-log" style="font-size:0.8rem; min-height:60px; max-height:150px; overflow-y:auto; font-family:monospace; color:#8b949e">
        Bereit.
      </div>
    </div>
  </div>

</div>

<script>
const API = 'api.php';
const WATT = [0, 1500, 3000, 4500, 6000, 7500, 9000];

// ── Heartbeat ────────────────────────────────────────────────
const HB_WARN    = 90;   // Sekunden bis "Verzögert"
const HB_OFFLINE = 120;  // Sekunden bis "Offline" + Banner

let lastReceived = null;  // ISO-String des letzten _received
let heartbeatTimer = null;

function updateHeartbeat() {
  if (!lastReceived) return;
  const ageS = Math.floor((Date.now() - new Date(lastReceived).getTime()) / 1000);
  const dot   = document.getElementById('hb-dot');
  const label = document.getElementById('hb-label');
  const age   = document.getElementById('hb-age');
  const banner = document.getElementById('offline-banner');
  const bannerAge = document.getElementById('banner-age');

  dot.className = 'hb-dot';
  if (ageS < HB_WARN) {
    dot.classList.add('hb-online');
    label.textContent = 'Online';
    label.style.color = '#28a745';
    banner.classList.remove('show');
  } else if (ageS < HB_OFFLINE) {
    dot.classList.add('hb-warn');
    label.textContent = 'Verzögert';
    label.style.color = '#fd7e14';
    banner.classList.remove('show');
  } else {
    dot.classList.add('hb-offline');
    label.textContent = 'Offline';
    label.style.color = '#dc3545';
    const m = Math.floor(ageS / 60), s = ageS % 60;
    bannerAge.textContent = m > 0 ? `${m}min ${s}s` : `${s}s`;
    banner.classList.add('show');
  }
  age.textContent = `(vor ${ageS}s)`;
}

// Heartbeat-Tick läuft unabhängig alle 60s (zusätzlich zum 5s-Refresh)
function startHeartbeatTimer() {
  clearInterval(heartbeatTimer);
  heartbeatTimer = setInterval(updateHeartbeat, 60000);
}

// ── Hilfsfunktionen ──────────────────────────────────────────
function wattColor(w) {
  if (w > 7500) return '#dc3545';
  if (w > 4500) return '#fd7e14';
  return '#28a745';
}

function uptimeStr(s) {
  if (s < 60) return s + 's';
  if (s < 3600) return Math.floor(s/60) + 'min';
  return Math.floor(s/3600) + 'h ' + Math.floor((s%3600)/60) + 'min';
}

function log(msg) {
  const el = document.getElementById('cmd-log');
  const ts = new Date().toLocaleTimeString('de-DE');
  el.innerHTML = `<span style="color:#58a6ff">[${ts}]</span> ${msg}<br>` + el.innerHTML;
}

function clearLog() {
  document.getElementById('cmd-log').innerHTML = 'Log geleert.';
}

// ── Steuerbefehl ─────────────────────────────────────────────
async function setStufe(stufe) {
  log(`Sende Stufe ${stufe} (${WATT[stufe]}W)…`);
  try {
    const resp = await fetch(API + '?action=send_cmd', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ topic: 'waveshare/heizstab', payload: { STUFE: stufe } })
    });
    const d = await resp.json();
    if (d.ok) log(`✓ Stufe ${stufe} in Warteschlange (${d.queued} Befehl(e))`);
    else       log(`✗ Fehler: ${JSON.stringify(d)}`);
  } catch(e) {
    log(`✗ Netzwerkfehler: ${e}`);
  }
}

// ── Daten-Refresh (alle 5s) ───────────────────────────────────
async function refresh() {
  try {
    const resp = await fetch(API + '?action=status&_=' + Date.now());
    if (!resp.ok) return;
    const d = await resp.json();
    if (d.error) {
      document.getElementById('refresh-status').textContent = 'Keine Daten';
      return;
    }

    // Heartbeat aktualisieren
    if (d._received) {
      lastReceived = d._received;
      updateHeartbeat();
    }

    const watt  = d.WATT  ?? 0;
    const stufe = d.STUFE ?? 0;

    // Watt
    const wd = document.getElementById('watt-display');
    wd.textContent = watt.toLocaleString('de-DE') + ' W';
    wd.style.color = wattColor(watt);
    document.getElementById('stufe-display').textContent = stufe;

    // Stufe-Buttons
    for (let s = 0; s <= 6; s++) {
      const btn = document.getElementById('btn-stufe-' + s);
      if (btn) btn.className = 'btn stufe-btn ' + (s === stufe ? 'btn-primary active-stufe' : 'btn-outline-secondary');
    }

    // Relais
    for (let i = 1; i <= 6; i++) {
      const col = document.getElementById('relay-col-' + i);
      if (!col) continue;
      const on = d['CH' + i] ?? 0;
      const inner = col.querySelector('.rounded');
      if (inner) inner.style.border = '1px solid ' + (on ? '#28a745' : '#30363d');
      const dot = col.querySelector('.relay-dot');
      if (dot) dot.className = 'relay-dot ' + (on ? 'relay-on' : 'relay-off');
    }

    // Info
    document.getElementById('uptime-display').textContent = uptimeStr(d.UPTIME ?? 0);
    document.getElementById('ip-display').textContent = d.IP ?? '—';
    document.getElementById('status-word').textContent = ((d.STATUS ?? 0) >>> 0).toString(2).padStart(6, '0');
    if (d._received) {
      document.getElementById('last-update').textContent =
        new Date(d._received).toLocaleTimeString('de-DE');
    }
    document.getElementById('refresh-status').textContent =
      'Aktualisiert ' + new Date().toLocaleTimeString('de-DE');

  } catch(e) {
    document.getElementById('refresh-status').textContent = 'Verbindungsfehler';
  }
}

// ── Refresh-Balken ───────────────────────────────────────────
function startRefreshBar() {
  const bar = document.getElementById('refresh-bar');
  bar.style.transition = 'none';
  bar.style.width = '100%';
  setTimeout(() => {
    bar.style.transition = 'width 5s linear';
    bar.style.width = '0%';
  }, 50);
}

// ── Start ────────────────────────────────────────────────────
refresh();
startRefreshBar();
startHeartbeatTimer();
setInterval(() => { refresh(); startRefreshBar(); }, 5000);
</script>
</body>
</html>
