<?php
declare(strict_types=1);

if (!defined('ABPT_ENV_LOADED')) {
    define('ABPT_ENV_LOADED', true);
    date_default_timezone_set('Asia/Kolkata');

    // Load .env from project root if present
    $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (is_file($envPath) && is_readable($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $eqPos = strpos($line, '=');
                if ($eqPos === false) {
                    continue;
                }
                $k = trim(substr($line, 0, $eqPos));
                $v = trim(substr($line, $eqPos + 1));
                if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                    $v = substr($v, 1, -1);
                }
                if ($k !== '' && getenv($k) === false) {
                    putenv("$k=$v");
                    $_ENV[$k] = $v;
                }
            }
        }
    }

    // Subdirectory-safe APP_BASE (e.g. '/abpt-crm' when deployed inside public_html/abpt-crm)
    $projRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appBase = '';
    if ($docRoot !== '' && stripos($projRoot, $docRoot) === 0) {
        $appBase = substr($projRoot, strlen($docRoot));
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (str_ends_with($scriptName, '/index.php')) {
            $appBase = substr($scriptName, 0, -strlen('/index.php'));
        }
    }
    if ($appBase === '/' || $appBase === '.' || $appBase === '\\') {
        $appBase = '';
    }
    define('APP_BASE', rtrim($appBase, '/'));
}

function app_env(string $key, string $default = ''): string
{
    $v = $_ENV[$key] ?? getenv($key);
    return ($v === false || $v === null || $v === '') ? $default : (string)$v;
}

function app_url(string $path = '/'): string
{
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }
    return APP_BASE . $path;
}

function e($val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function db_config(): array
{
    return [
        'host' => app_env('DB_HOST', 'localhost'),
        'port' => (int)app_env('DB_PORT', '3306'),
        'database' => app_env('DB_NAME', 'rahulrsk_abptone'),
        'user' => app_env('DB_USER', ''),
        'password' => app_env('DB_PASS', ''),
    ];
}

function format_db_error(Throwable $e): array
{
    $msg = $e->getMessage();
    $code = (string)$e->getCode();
    $hint = 'Verify DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS in .env.';
    if (stripos($msg, 'timed out') !== false || stripos($msg, '2002') !== false) {
        $hint = 'Unable to reach MySQL host/port. On cPanel, set DB_HOST=localhost in .env.';
    } elseif (stripos($msg, '1045') !== false || stripos($msg, 'Access denied') !== false) {
        $hint = 'Invalid MySQL username/password or missing database privileges.';
    } elseif (stripos($msg, '1049') !== false || stripos($msg, 'Unknown database') !== false) {
        $hint = 'Database does not exist. Verify DB_NAME in .env.';
    }
    return ['code' => $code ?: 'DB_ERROR', 'message' => $msg, 'hint' => $hint];
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = db_config();
    if ($cfg['user'] === '') {
        throw new RuntimeException('MySQL credentials are not configured (missing DB_USER in .env).');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['database']);
    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::ATTR_TIMEOUT => 10,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
    ]);
    return $pdo;
}

function db_bind_execute(PDOStatement $stmt, array $params): void
{
    foreach (array_values($params) as $i => $v) {
        $type = is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue($i + 1, is_bool($v) ? ($v ? 1 : 0) : $v, $type);
    }
    $stmt->execute();
}

function query_all(string $sql, array $params = []): array
{
    $stmt = ensure_db()->prepare($sql);
    db_bind_execute($stmt, $params);
    return $stmt->fetchAll();
}

function query_one(string $sql, array $params = []): ?array
{
    return query_all($sql, $params)[0] ?? null;
}

function exec_run(string $sql, array $params = []): array
{
    $pdo = ensure_db();
    $stmt = $pdo->prepare($sql);
    db_bind_execute($stmt, $params);
    return ['insertId' => (int)$pdo->lastInsertId(), 'affectedRows' => (int)$stmt->rowCount()];
}

function table_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $map = [];
        foreach (ensure_db()->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $row) {
            $f = (string)($row['Field'] ?? '');
            if ($f !== '') {
                $map[strtolower($f)] = $f;
            }
        }
        $cache[$table] = $map;
    }
    return $cache[$table];
}

function verify_password_abpt(string $password, ?string $stored): bool
{
    if (!$stored) {
        return false;
    }
    if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$2a$') || str_starts_with($stored, '$argon2')) {
        return password_verify($password, $stored);
    }
    if (strlen($stored) === 64 && ctype_xdigit($stored)) {
        return hash_equals(strtolower($stored), hash('sha256', $password));
    }
    return hash_equals($stored, $password);
}
