<?php
declare(strict_types=1);

use App\Service\CommerceNotifications;
use App\Service\CommercePurchases;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 2 || !in_array($argv[1], ['--check', '--send'], true)) {
    fwrite(STDERR, "Use --check or --send\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
define('SOURCE_DOMAIN', $root);
require $root . '/config_database.php';
require $root . '/coredaca/vendor/autoload.php';
$app = new App\Application($root . '/coredaca/config');
$app->bootstrap();
$controller = new Cake\Controller\Controller(new Cake\Http\ServerRequest());
$email = $controller->loadComponent('Email');
if (!CommercePurchases::installed()) throw new RuntimeException('Commerce tables are missing.');

$attempted = 0;
$sent = 0;
if ($argv[1] === '--send') {
    $sent = CommerceNotifications::retry(static function (array $message) use ($email, &$attempted) {
        if ($attempted++ > 0) usleep(600000);
        return $email->sendEmail($message);
    });
}
$outstanding = CommercePurchases::db()->execute(
    "SELECT status, COUNT(*) AS total FROM commerce_notifications WHERE status <> 'sent' GROUP BY status"
)->fetchAll('assoc');
echo json_encode([
    'at' => date(DATE_ATOM), 'mode' => $argv[1], 'attempted' => $attempted, 'sent' => $sent,
    'outstanding' => array_column($outstanding, 'total', 'status'),
]) . "\n";
exit($sent < $attempted ? 1 : 0);
