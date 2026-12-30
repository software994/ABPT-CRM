<?php
/*
 * db.php — Single Database Connection (PDO), .env Loader, and Common Helpers
 * Compatible with PHP 5.4+ and PHP 8.x.
 * Keep this file in the project root (matches new3/db.php style).
 */

if (!defined('ABPT_ENV_LOADED')) {
    define('ABPT_ENV_LOADED', true);
    date_default_timezone_set('Asia/Kolkata');

    // Load .env from project root if present
    $envPath = __DIR__ . DIRECTORY_SEPARATOR . '.env';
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

    // Subdirectory-safe APP_BASE (e.g. '/connect' or '/abpt-crm' inside public_html/)
    $realProj = realpath(__DIR__);
    $projRoot = str_replace('\\', '/', $realProj ? $realProj : __DIR__);
    $docRootRaw = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
    $realDoc = $docRootRaw !== '' ? realpath($docRootRaw) : false;
    $docRoot = str_replace('\\', '/', $realDoc ? $realDoc : '');
    $appBase = '';
    if ($docRoot !== '' && stripos($projRoot, $docRoot) === 0) {
        $appBase = substr($projRoot, strlen($docRoot));
    } else {
        $scriptName = str_replace('\\', '/', isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
        $baseFile = basename($scriptName);
        if (in_array($baseFile, array('index.php', 'index_user.php', 'chk_login.php', 'logout.php'), true)) {
            $appBase = dirname($scriptName);
        }
    }
    if ($appBase === '/' || $appBase === '.' || $appBase === '\\') {
        $appBase = '';
    }
    define('APP_BASE', rtrim($appBase, '/'));
}

require_once __DIR__ . '/include/tables.php';

/**
 * PHP 5.4+ safe timing-constant string comparison polyfill.
 * Used in: db.php (verify_password_abpt)
 */
function abpt_hash_equals($known, $user)
{
    if (function_exists('hash_equals')) {
        return hash_equals($known, $user);
    }
    $known = (string)$known;
    $user = (string)$user;
    if (strlen($known) !== strlen($user)) {
        return false;
    }
    $res = $known ^ $user;
    $ret = 0;
    for ($i = strlen($res) - 1; $i >= 0; $i--) {
        $ret |= ord($res[$i]);
    }
    return $ret === 0;
}

/**
 * PHP 5.4+ safe random hex token generator.
 * Used in: include/queries.php (sessions_create)
 */
function abpt_random_hex($bytes = 24)
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes($bytes));
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes($bytes));
    }
    return substr(hash('sha256', uniqid(mt_rand(), true) . microtime(true)), 0, $bytes * 2);
}

/**
 * Reads an environment variable from $_ENV / getenv(), falling back to $default.
 * Used in: db.php (db_config)
 */
function app_env($key, $default = '')
{
    $v = isset($_ENV[$key]) ? $_ENV[$key] : getenv($key);
    return ($v === false || $v === null || $v === '') ? $default : (string)$v;
}

/**
 * Builds a subdirectory-safe URL prefixed with APP_BASE.
 * Used in: index.php, chk_login.php, logout.php, index_user.php, include/session.php, include/header.php
 */
function app_url($path = '/')
{
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }
    return APP_BASE . $path;
}

/**
 * Escapes a value for safe HTML output (UTF-8, ENT_QUOTES).
 * Used in: index.php, include/header.php, include/footer.php
 */
function e($val)
{
    return htmlspecialchars((string)(isset($val) ? $val : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sends a JSON response with HTTP status and no-cache headers, then exits.
 * Used in: index.php, chk_login.php, index_user.php, include/session.php (json_ok, json_err)
 */
function json_out(array $data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Returns MySQL connection settings resolved from .env.
 * Used in: db.php (get_pdo)
 */
function db_config()
{
    return array(
        'host' => app_env('DB_HOST', 'localhost'),
        'port' => (int)app_env('DB_PORT', '3306'),
        'database' => app_env('DB_NAME', 'rahulrsk_abptone'),
        'user' => app_env('DB_USER', ''),
        'password' => app_env('DB_PASS', ''),
    );
}

/**
 * Converts a database Exception into a user-friendly code, message, and hint.
 * Used in: index.php, chk_login.php
 */
function format_db_error(Exception $e)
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
    return array('code' => $code ? $code : 'DB_ERROR', 'message' => $msg, 'hint' => $hint);
}

/**
 * Returns the shared singleton PDO connection to the portal MySQL database.
 * Used in: include/tables.php (ensure_db)
 */
function get_pdo()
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
    $pdo = new PDO($dsn, $cfg['user'], $cfg['password'], array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::ATTR_TIMEOUT => 10,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
    ));
    return $pdo;
}

/**
 * Binds positional params with proper PDO types (int/bool -> PARAM_INT, null -> PARAM_NULL) and executes.
 * Used in: db.php (query_all, exec_run)
 */
function db_bind_execute(PDOStatement $stmt, array $params)
{
    foreach (array_values($params) as $i => $v) {
        $type = (is_int($v) || is_bool($v)) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue($i + 1, is_bool($v) ? ($v ? 1 : 0) : $v, $type);
    }
    $stmt->execute();
}

/**
 * Runs a parameterized SELECT query and returns all matching rows.
 * Used in: db.php (query_one), include/queries.php
 */
function query_all($sql, array $params = array())
{
    $stmt = ensure_db()->prepare($sql);
    db_bind_execute($stmt, $params);
    return $stmt->fetchAll();
}

/**
 * Runs a parameterized SELECT query and returns the first row or null.
 * Used in: include/queries.php
 */
function query_one($sql, array $params = array())
{
    $rows = query_all($sql, $params);
    return isset($rows[0]) ? $rows[0] : null;
}

/**
 * Runs a parameterized INSERT/UPDATE/DELETE and returns insertId and affectedRows.
 * Used in: db.php (db_insert, db_update)
 */
function exec_run($sql, array $params = array())
{
    $pdo = ensure_db();
    $stmt = $pdo->prepare($sql);
    db_bind_execute($stmt, $params);
    return array('insertId' => (int)$pdo->lastInsertId(), 'affectedRows' => (int)$stmt->rowCount());
}

/**
 * Normalizes a WHERE argument (SQL string or key=>value array) into SQL + bound params.
 * Used in: db.php (db_list, db_update)
 */
function db_build_where($where, array $params = array())
{
    if (is_array($where)) {
        if (empty($where)) {
            return array('sql' => '', 'params' => $params);
        }
        $clauses = array();
        $bind = array();
        foreach ($where as $col => $val) {
            if ($val === null) {
                $clauses[] = '`' . str_replace('`', '', (string)$col) . '` IS NULL';
            } else {
                $clauses[] = '`' . str_replace('`', '', (string)$col) . '` = ?';
                $bind[] = $val;
            }
        }
        return array('sql' => implode(' AND ', $clauses), 'params' => array_merge($bind, $params));
    }
    return array('sql' => trim((string)$where), 'params' => $params);
}

/**
 * Universal SELECT list helper across any table:
 *   db_list($cols = '*', $table = '', $where = '', $limit = '', $groupBy = '', $orderBy = '', $params = array())
 *
 * Examples:
 *   db_list('*', tbl_invoices, 'customer_name = ?', 5, '', 'invoice_date DESC', array($name))
 *   db_list(array('user_id', 'user_name'), tbl_users, array('user_status' => 'active'))
 *
 * Used in: db.php (db_one), include/queries.php, user/user_profile.php
 */
function db_list($cols = '*', $table = '', $where = '', $limit = '', $groupBy = '', $orderBy = '', array $params = array())
{
    if (trim((string)$table) === '') {
        throw new InvalidArgumentException('Table name is required for db_list().');
    }
    $colSql = is_array($cols) ? implode(', ', $cols) : trim((string)$cols);
    if ($colSql === '') {
        $colSql = '*';
    }

    $w = db_build_where($where, $params);
    $sql = 'SELECT ' . $colSql . ' FROM ' . $table;
    if ($w['sql'] !== '') {
        $sql .= ' WHERE ' . $w['sql'];
    }
    if (trim((string)$groupBy) !== '') {
        $sql .= ' GROUP BY ' . trim((string)$groupBy);
    }
    if (trim((string)$orderBy) !== '') {
        $sql .= ' ORDER BY ' . trim((string)$orderBy);
    }
    if ($limit !== '' && $limit !== null && $limit !== 0 && $limit !== '0') {
        if (is_numeric($limit) && (int)$limit > 0) {
            $sql .= ' LIMIT ' . (int)$limit;
        } elseif (preg_match('/^\s*(\d+)\s*(?:,\s*(\d+))?\s*$/', (string)$limit, $m)) {
            $sql .= isset($m[2]) ? (' LIMIT ' . (int)$m[1] . ', ' . (int)$m[2]) : (' LIMIT ' . (int)$m[1]);
        }
    }

    return query_all($sql, $w['params']);
}

/**
 * Universal single-row SELECT helper built on top of db_list() with LIMIT 1.
 * Used in: chk_login.php, include/session.php
 */
function db_one($cols = '*', $table = '', $where = '', $orderBy = '', array $params = array())
{
    $rows = db_list($cols, $table, $where, 1, '', $orderBy, $params);
    return isset($rows[0]) ? $rows[0] : null;
}

/**
 * Universal parameterized INSERT helper for any table.
 * Supports array('__raw' => 'NOW()') for SQL expressions. Returns insertId and affectedRows.
 * Used in: chk_login.php, include/queries.php
 */
function db_insert($table, array $data)
{
    $cols = array();
    $placeholders = array();
    $params = array();
    foreach ($data as $col => $val) {
        $cols[] = '`' . str_replace('`', '', (string)$col) . '`';
        if (is_array($val) && isset($val['__raw'])) {
            $placeholders[] = (string)$val['__raw'];
        } else {
            $placeholders[] = '?';
            $params[] = $val;
        }
    }
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
    return exec_run($sql, $params);
}

/**
 * Universal parameterized UPDATE helper for any table.
 * Supports array('__raw' => 'NOW()') for SQL expressions. Returns affectedRows.
 * Used in: include/session.php, logout.php
 */
function db_update($table, array $data, $where = '', array $params = array())
{
    $sets = array();
    $bind = array();
    foreach ($data as $col => $val) {
        $c = '`' . str_replace('`', '', (string)$col) . '`';
        if (is_array($val) && isset($val['__raw'])) {
            $sets[] = $c . ' = ' . (string)$val['__raw'];
        } else {
            $sets[] = $c . ' = ?';
            $bind[] = $val;
        }
    }
    $w = db_build_where($where, $params);
    $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $sets);
    if ($w['sql'] !== '') {
        $sql .= ' WHERE ' . $w['sql'];
    }
    return exec_run($sql, array_merge($bind, $w['params']));
}

/**
 * Lists and caches column names of $table as lowercase => actual field name.
 * Used in: include/queries.php
 */
function table_columns($table)
{
    static $cache = array();
    if (!isset($cache[$table])) {
        $map = array();
        foreach (ensure_db()->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $row) {
            $f = isset($row['Field']) ? (string)$row['Field'] : '';
            if ($f !== '') {
                $map[strtolower($f)] = $f;
            }
        }
        $cache[$table] = $map;
    }
    return $cache[$table];
}

/**
 * Verifies a plaintext password against bcrypt/argon2, SHA-256 hex, or plain stored value (PHP 5.4 safe).
 * Used in: chk_login.php
 */
function verify_password_abpt($password, $stored)
{
    if (!$stored) {
        return false;
    }
    if (strpos($stored, '$2y$') === 0 || strpos($stored, '$2a$') === 0 || strpos($stored, '$argon2') === 0) {
        if (function_exists('password_verify')) {
            return password_verify($password, $stored);
        }
        return abpt_hash_equals($stored, crypt($password, $stored));
    }
    if (strlen($stored) === 64 && ctype_xdigit($stored)) {
        return abpt_hash_equals(strtolower($stored), hash('sha256', $password));
    }
    return abpt_hash_equals($stored, $password);
}
