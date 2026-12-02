<?php
declare(strict_types=1);

$envCandidates = [dirname(__DIR__) . '/.env', dirname(__DIR__, 2) . '/.env', '/etc/tudoprapet-hub.env'];
require_once __DIR__ . '/app/Env.php';
foreach ($envCandidates as $candidate) {
    if (is_file($candidate)) { Env::load($candidate); break; }
}
require_once __DIR__ . '/app/Database.php';
require_once __DIR__ . '/app/Crypto.php';
require_once __DIR__ . '/app/Http.php';
require_once __DIR__ . '/app/Profit.php';
require_once __DIR__ . '/app/Repositories.php';
require_once __DIR__ . '/app/Integrations.php';
require_once __DIR__ . '/app/Pdf.php';
require_once __DIR__ . '/app/Reports.php';

date_default_timezone_set('America/Sao_Paulo');
if (PHP_SAPI !== 'cli') {
    session_name('TPP_HUB');
    session_set_cookie_params(['httponly' => true, 'secure' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}
