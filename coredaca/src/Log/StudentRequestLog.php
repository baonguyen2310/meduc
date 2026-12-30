<?php
declare(strict_types=1);

namespace App\Log;

use App\Service\MemberRemember;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\ServerRequest;
use Cake\Log\Engine\FileLog;
use Cake\Routing\Router;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/** Correlate a learner's request without retaining request bodies, cookies or exception arguments. */
final class StudentRequestLog
{
    public const ATTRIBUTE = 'meduc.student_request_log';
    public const HEADER = 'X-Request-ID';

    private $id;
    private $startedAt;
    private $reason;
    private $exception;
    private $originalStatus;
    private $studentId;
    private static $file;

    public function __construct()
    {
        $this->id = bin2hex(random_bytes(8));
        $this->startedAt = microtime(true);
    }

    public static function forRequest(ServerRequestInterface $request): ?self
    {
        $log = $request->getAttribute(self::ATTRIBUTE);
        return $log instanceof self ? $log : null;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function markFailure(string $reason, ?Throwable $error = null): void
    {
        $this->reason = $reason;
        if (!$error) {
            return;
        }

        // Record the exception chain and source locations without values supplied by the request or database.
        $this->exception = [];
        for ($cause = $error; $cause && count($this->exception) < 5; $cause = $cause->getPrevious()) {
            $code = (string)$cause->getCode();
            $this->exception[] = [
                'type' => get_class($cause),
                'code' => preg_match('/^[A-Z0-9]{1,10}$/D', $code) ? $code : null,
                'source' => $this->sourceLocation($cause),
                'application_caller' => $this->applicationCaller($cause),
            ];
        }
    }

    public function recordException(ServerRequestInterface $request, Throwable $error): void
    {
        $request = $this->routedRequest($request);
        // Match Cake's renderer, which also honors statuses on exceptions such as MissingControllerException.
        $code = (int)$error->getCode();
        $this->originalStatus = $code >= 400 && $code <= 599 ? $code : 500;
        $reason = $error instanceof InvalidCsrfTokenException ? $this->csrfReason($request, $error) : 'unhandled_exception';
        $this->markFailure($reason, $error);
        $this->write($request, $this->originalStatus, 'exception');
    }

    public function finish(ServerRequestInterface $request, int $status, ?int $applicationStatus = null): void
    {
        if ($this->originalStatus === $status) {
            return; // The exception was already recorded before the error page was rendered.
        }

        $request = $this->routedRequest($request);
        $controller = $request->getAttribute('params', [])['controller'] ?? null;
        if ($status >= 400 || $applicationStatus !== null || $this->reason || $controller === 'QuizsAnswer') {
            $this->write($request, $status, 'response', $applicationStatus);
        }
    }

    private function write(ServerRequestInterface $request, int $status, string $phase, ?int $applicationStatus = null): void
    {
        $params = (array)$request->getAttribute('params', []);
        if (($params['plugin'] ?? null) === 'Admin') {
            return;
        }

        try {
            $student = $this->studentId($request);
            if ($status === 404 && !$student && ($params['controller'] ?? null) !== 'QuizsAnswer') {
                return; // Ignore anonymous missing pages and asset probes.
            }

            $failed = $status >= 400 || $applicationStatus !== null || $this->reason !== null;
            $reason = $this->reason ?? ($applicationStatus !== null ? 'application_rejected' : ($failed ? 'http_' . $status : null));
            $entry = [
                'at' => (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d\TH:i:s.vP'),
                'request_id' => $this->id,
                'student_id' => $student,
                'route' => $params['_matchedRoute'] ?? null,
                'controller' => $params['controller'] ?? null,
                'action' => $params['action'] ?? null,
                'method' => $request->getMethod(),
                'phase' => $phase,
                'outcome' => $failed ? 'error' : 'success',
                'http_status' => $status,
                'application_status' => $applicationStatus,
                'original_http_status' => $this->originalStatus,
                'reason' => $reason,
                'exception' => $this->exception,
                'duration_ms' => (int)round((microtime(true) - $this->startedAt) * 1000),
            ];
            if (($params['controller'] ?? null) === 'QuizsAnswer') {
                $data = (array)$request->getParsedBody();
                $entry['product_id'] = $this->positiveId($params['product'] ?? $data['product_id'] ?? null);
                $entry['quiz_id'] = $this->positiveId($params['quiz'] ?? $data['quiz_id'] ?? null);
            }

            $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json !== false) {
                @$this->file()->log($status >= 500 ? 'error' : ($failed ? 'warning' : 'info'), $json);
            }
        } catch (Throwable $error) {
            // Diagnostics must not decide whether a learner can use the site.
            error_log('MedUC student diagnostics unavailable for request ' . $this->id);
        }
    }

    private function routedRequest(ServerRequestInterface $request): ServerRequestInterface
    {
        // Routing and CSRF use immutable requests. Their copies share this log instance.
        $routed = Router::getRequest();
        return $routed && self::forRequest($routed) === $this ? $routed : $request;
    }

    private function studentId(ServerRequestInterface $request): ?int
    {
        if ($this->studentId !== null) {
            return $this->studentId ?: null;
        }
        if (!($request instanceof ServerRequest)) {
            return null;
        }

        $id = 0;
        try {
            $session = $request->getSession();
            if ($session->started() || $request->getCookie(session_name())) {
                $id = (int)$session->read(MEMBER . '.id');
            }
            if (!$id && $this->exception) {
                // An early rejection can happen before the controller restores a remembered login.
                $id = MemberRemember::rememberedCustomerId($request) ?? 0;
            }
        } catch (Throwable $error) {
            // The original error still needs to be recorded if session or account storage is unavailable.
        }
        $this->studentId = $id;
        return $id ?: null;
    }

    private function csrfReason(ServerRequestInterface $request, InvalidCsrfTokenException $error): string
    {
        $cookie = $request->getCookieParams()['csrfToken'] ?? null;
        if (!is_string($cookie) || $cookie === '') {
            return 'csrf_cookie_missing';
        }
        if ($error->getMessage() === __d('cake', 'Missing or invalid CSRF cookie.')) {
            return 'csrf_cookie_invalid';
        }

        $body = (array)$request->getParsedBody();
        $sentToken = $request->getHeaderLine('X-CSRF-Token') !== '' || !empty($body['_csrfToken']);
        return $sentToken ? 'csrf_token_mismatch' : 'csrf_token_missing';
    }

    private function positiveId($value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private function sourceLocation(Throwable $error): string
    {
        $root = rtrim(SOURCE_DOMAIN, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $file = $error->getFile();
        return (strpos($file, $root) === 0 ? substr($file, strlen($root)) : basename($file)) . ':' . $error->getLine();
    }

    private function applicationCaller(Throwable $error): ?string
    {
        $root = rtrim(SOURCE_DOMAIN, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $source = $root . 'coredaca' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        foreach ($error->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line']) && strpos($frame['file'], $source) === 0) {
                return substr($frame['file'], strlen($root)) . ':' . $frame['line'];
            }
        }
        return null;
    }

    private function file(): FileLog
    {
        if (!self::$file) {
            $directory = dirname(rtrim(SOURCE_DOMAIN, DIRECTORY_SEPARATOR)) . DIRECTORY_SEPARATOR . 'meduc-diagnostics';
            if ((!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) || !is_writable($directory)) {
                throw new \RuntimeException('Could not create the diagnostics directory.');
            }

            self::$file = new FileLog([
                'path' => $directory . DIRECTORY_SEPARATOR,
                'file' => 'student-requests',
                'mask' => 0600,
            ]);
        }

        return self::$file;
    }
}
