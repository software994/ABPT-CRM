<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$acctId = isset($argv[1]) ? (int)$argv[1] : 347;
try {
    $pdo = ensure_db();
    $res = sync_customer_from_mis($pdo, $acctId);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'MIS Sync Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
