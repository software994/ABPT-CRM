<?php
/**
 * ABPT CRM — Secure HTTPS MySQL Bridge for cPanel Shared Hosting
 * Upload this file to: /home/rahulrsk/public_html/abpt-db-bridge.php
 * URL becomes: https://rskinfracon.in/abpt-db-bridge.php
 *
 * Allows Vercel serverless functions & local Next.js dev to connect to
 * cPanel's local MySQL (localhost:3306) over HTTPS when external port 3306 is firewalled.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// === CONFIGURE THESE 4 VALUES BEFORE UPLOADING TO cPANEL ===
define('BRIDGE_SECRET', 'CHANGE_ME_TO_A_LONG_RANDOM_SECRET');
define('MYSQL_HOST', 'localhost');
define('MYSQL_DB', 'rahulrsk_abptone');
define('MYSQL_USER', 'rahulrsk_shubham');
define('MYSQL_PASS', 'YOUR_CPANEL_MYSQL_PASSWORD');
// ===========================================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok' => true,
        'service' => 'ABPT CRM MySQL HTTPS Bridge',
        'php_version' => PHP_VERSION,
        'configured' => BRIDGE_SECRET !== 'CHANGE_ME_TO_A_LONG_RANDOM_SECRET' && MYSQL_PASS !== 'YOUR_CPANEL_MYSQL_PASSWORD',
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$incomingKey = '';
if (isset($_SERVER['HTTP_X_BRIDGE_KEY'])) {
    $incomingKey = (string)$_SERVER['HTTP_X_BRIDGE_KEY'];
} elseif (isset($_SERVER['HTTP_AUTHORIZATION']) && stripos($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ') === 0) {
    $incomingKey = trim(substr($_SERVER['HTTP_AUTHORIZATION'], 7));
} elseif (function_exists('getallheaders')) {
    $hdrs = getallheaders();
    foreach ($hdrs as $k => $v) {
        $lk = strtolower($k);
        if ($lk === 'x-bridge-key') {
            $incomingKey = (string)$v;
            break;
        }
        if ($lk === 'authorization' && stripos($v, 'Bearer ') === 0) {
            $incomingKey = trim(substr($v, 7));
            break;
        }
    }
}

if (
    BRIDGE_SECRET === 'CHANGE_ME_TO_A_LONG_RANDOM_SECRET' ||
    !$incomingKey ||
    !hash_equals(BRIDGE_SECRET, $incomingKey)
) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized bridge request']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true);
if (is_array($payload) && isset($payload['b64'])) {
    $decoded = base64_decode((string)$payload['b64'], true);
    $payload = json_decode($decoded ?: '{}', true);
}
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

try {
    $dsn = 'mysql:host=' . MYSQL_HOST . ';dbname=' . MYSQL_DB . ';charset=utf8mb4';
    $pdo = new PDO($dsn, MYSQL_USER, MYSQL_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
    ]);

    $action = $payload['action'] ?? 'exec';

    if ($action === 'ping') {
        $ver = $pdo->query('SELECT VERSION() AS mysql_version, DATABASE() AS active_db')->fetch();
        $tbl = $pdo->query('SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema = DATABASE()')->fetch();
        echo json_encode([
            'ok' => true,
            'mysql_version' => $ver['mysql_version'] ?? '',
            'active_db' => $ver['active_db'] ?? MYSQL_DB,
            'tables_count' => (int)($tbl['tables_count'] ?? 0),
        ]);
        exit;
    }

    if ($action === 'batch') {
        $sql = (string)($payload['sql'] ?? '');
        if (!$sql) {
            throw new Exception('Empty batch SQL');
        }
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql);
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $pdo->exec($part);
            }
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    $sql = (string)($payload['sql'] ?? '');
    $params = is_array($payload['params'] ?? null) ? array_values($payload['params']) : [];
    if (!$sql) {
        throw new Exception('Empty SQL statement');
    }

    $stmt = $pdo->prepare($sql);
    $normParams = array_map(function ($p) {
        if (is_bool($p)) return $p ? 1 : 0;
        return $p;
    }, $params);
    $stmt->execute($normParams);

    if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i', $sql)) {
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'rows' => $rows]);
    } else {
        echo json_encode([
            'ok' => true,
            'rows' => [],
            'insertId' => (int)$pdo->lastInsertId(),
            'affectedRows' => (int)$stmt->rowCount(),
        ]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
        'code' => (string)$e->getCode(),
    ]);
}
