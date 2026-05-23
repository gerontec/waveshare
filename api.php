<?php
// Waveshare ESP32 Bridge API
// GET  ?action=status           → letzter Status als JSON
// GET  ?action=poll_cmd&key=K   → nächsten MQTT-Befehl holen + löschen (für Bridge)
// POST ?action=push&key=K       → Status vom Bridge empfangen
// POST ?action=send_cmd         → Befehl vom Frontend (kein Auth nötig - Heimnetz)

define('API_KEY',     'ws_bridge_2026');
define('DATA_DIR',    __DIR__ . '/data/');
define('STATUS_FILE', DATA_DIR . 'status.json');
define('CMD_FILE',    DATA_DIR . 'cmd.json');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$action = $_GET['action'] ?? $_POST['action'] ?? 'status';
$key    = $_GET['key'] ?? $_POST['key'] ?? '';

// ---- Status abfragen (Frontend) ----
if ($action === 'status') {
    if (!file_exists(STATUS_FILE)) {
        echo json_encode(['error' => 'no data yet']);
        exit;
    }
    $data = json_decode(file_get_contents(STATUS_FILE), true);
    echo json_encode($data);
    exit;
}

// ---- Status empfangen (Bridge → Server) ----
if ($action === 'push') {
    if ($key !== API_KEY) { http_response_code(403); echo json_encode(['error'=>'forbidden']); exit; }
    $body = file_get_contents('php://input');
    $d = json_decode($body, true);
    if (!$d) { http_response_code(400); echo json_encode(['error'=>'bad json']); exit; }
    $d['_received'] = date('c');
    file_put_contents(STATUS_FILE, json_encode($d));
    echo json_encode(['ok' => true]);
    exit;
}

// ---- Befehl vom Frontend senden ----
if ($action === 'send_cmd') {
    $body = file_get_contents('php://input');
    $cmd = json_decode($body, true);
    if (!isset($cmd['topic'], $cmd['payload'])) {
        http_response_code(400); echo json_encode(['error'=>'topic+payload required']); exit;
    }
    $queue = [];
    if (file_exists(CMD_FILE)) $queue = json_decode(file_get_contents(CMD_FILE), true) ?? [];
    $queue[] = ['topic' => $cmd['topic'], 'payload' => $cmd['payload'], 'ts' => time()];
    file_put_contents(CMD_FILE, json_encode($queue));
    echo json_encode(['ok' => true, 'queued' => count($queue)]);
    exit;
}

// ---- Bridge holt Befehle ab ----
if ($action === 'poll_cmd') {
    if ($key !== API_KEY) { http_response_code(403); echo json_encode(['error'=>'forbidden']); exit; }
    if (!file_exists(CMD_FILE) || filesize(CMD_FILE) < 3) {
        echo json_encode(['cmd' => null]);
        exit;
    }
    $queue = json_decode(file_get_contents(CMD_FILE), true) ?? [];
    if (empty($queue)) { echo json_encode(['cmd' => null]); exit; }
    $cmd = array_shift($queue);
    file_put_contents(CMD_FILE, json_encode($queue));
    echo json_encode(['cmd' => $cmd]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'unknown action']);
