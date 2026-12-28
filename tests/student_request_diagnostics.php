<?php
/** Exercise the real CSRF middleware and the fallback when rendering an error fails. */
declare(strict_types=1);

use App\Log\StudentRequestLog;
use App\Middleware\StudentRequestMiddleware;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Error\ErrorHandler;
use Cake\Error\ExceptionRendererInterface;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Cake\Utility\Security;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--fixtures') exit(1);
$loader = require ($argv[2] ?? dirname(__DIR__) . '/coredaca/vendor/autoload.php');
$loader->setPsr4('App\\', dirname(__DIR__) . '/coredaca/src');
Configure::write('App.namespace', 'App');
Cache::setConfig('_cake_core_', ['className' => 'Array']);

$fixture = sys_get_temp_dir() . '/meduc-diagnostics-test-' . bin2hex(random_bytes(6));
define('SOURCE_DOMAIN', $fixture . '/public_html');
define('MEMBER', 'member');
mkdir(SOURCE_DOMAIN, 0700, true);
$logFile = $fixture . '/meduc-diagnostics/student-requests.log';

function requireDiagnostic(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function readDiagnostics(string $file): array
{
    return array_map(static function (string $line): array {
        return json_decode(substr($line, strpos($line, '{')), true, 32, JSON_THROW_ON_ERROR);
    }, file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
}

try {
    Security::setSalt('isolated-diagnostics-fixture');
    $csrf = new CsrfProtectionMiddleware(['httponly' => true]);
    $cookie = $csrf->createToken();
    $stale = $csrf->createToken();
    $session = new class extends Session {
        public function started(): bool { return true; }
        public function read(?string $name = null) { return $name === 'member.id' ? 9001 : null; }
    };
    $base = new ServerRequest([
        'url' => '/khoa-hoc/bai-tap/516/16279?private=redact-fixture-query',
        'environment' => ['REQUEST_METHOD' => 'POST'],
        'cookies' => ['csrfToken' => $cookie],
        'session' => $session,
    ]);
    $handler = new class($csrf) implements RequestHandlerInterface {
        private $csrf;
        public function __construct(CsrfProtectionMiddleware $csrf) { $this->csrf = $csrf; }
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            $routed = $request->withAttribute('params', [
                'controller' => 'QuizsAnswer', 'action' => 'player', 'product' => '516', 'quiz' => '16279',
                '_matchedRoute' => '/khoa-hoc/bai-tap/:product/:quiz',
            ]);
            Router::setRequest($routed);
            return $this->csrf->process($routed, new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return (new Response())->withType('json')->withStringBody('{"code":"success","data":[]}');
                }
            });
        }
    };
    $middleware = new StudentRequestMiddleware(new ErrorHandler([
        'log' => false,
        'exceptionRenderer' => static function () use ($logFile): ExceptionRendererInterface {
            requireDiagnostic(readDiagnostics($logFile)[0]['reason'] === 'csrf_token_mismatch', 'Record the rejected request before rendering its error.');
            return new class implements ExceptionRendererInterface {
                public function render(): ResponseInterface { throw new RuntimeException('Fixture error page is unavailable.'); }
            };
        },
    ]));

    $rejected = $middleware->process($base->withHeader('X-CSRF-Token', $stale), $handler);
    $id = $rejected->getHeaderLine(StudentRequestLog::HEADER);
    $entries = readDiagnostics($logFile);
    requireDiagnostic($rejected->getStatusCode() === 500 && count($entries) === 2, 'Keep both the original rejection and the fallback response.');
    foreach ($entries as $entry) {
        requireDiagnostic($entry['request_id'] === $id && $entry['student_id'] === 9001 && $entry['quiz_id'] === 16279, 'Tie both records to the response and authenticated learner.');
        requireDiagnostic($entry['original_http_status'] === 403, 'Preserve the original HTTP status.');
    }
    $retried = $middleware->process($base->withHeader('X-CSRF-Token', $cookie), $handler);
    $entries = readDiagnostics($logFile);
    requireDiagnostic($retried->getStatusCode() === 200 && count($entries) === 3 && $entries[2]['outcome'] === 'success', 'Record the successful retry.');
    requireDiagnostic($entries[2]['request_id'] === $retried->getHeaderLine(StudentRequestLog::HEADER) && $entries[2]['request_id'] !== $id, 'Each request has its own support code.');
    $plain = (new Response())->withType('json')->withStringBody('{"code":"success","data":[]}');
    requireDiagnostic($retried->getBody()->tell() === $plain->getBody()->tell(), 'Inspecting a JSON response must preserve its stream position.');

    $other = $middleware->process($base, new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            Router::setRequest($request->withAttribute('params', ['controller' => 'DocumentDownload', 'action' => 'purchase']));
            return (new Response())->withType('json')->withStringBody('{"code":"error","status":422,"message":"redact-fixture-body"}');
        }
    });
    $entries = readDiagnostics($logFile);
    requireDiagnostic($other->getStatusCode() === 200 && count($entries) === 4, 'Capture application errors with a successful HTTP status.');
    requireDiagnostic($entries[3]['application_status'] === 422 && $entries[3]['controller'] === 'DocumentDownload', 'Retain the application status and operation.');

    $raw = file_get_contents($logFile);
    foreach ([$cookie, $stale, 'redact-fixture-query', 'redact-fixture-body'] as $secret) {
        requireDiagnostic(strpos($raw, $secret) === false, 'Keep request secrets out of diagnostics.');
    }
    echo "Student request diagnostics fixtures passed.\n";
} finally {
    if (is_file($logFile)) unlink($logFile);
    if (is_dir(dirname($logFile))) rmdir(dirname($logFile));
    rmdir(SOURCE_DOMAIN);
    rmdir($fixture);
}
