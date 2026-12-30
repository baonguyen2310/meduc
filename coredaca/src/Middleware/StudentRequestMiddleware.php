<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Log\StudentRequestLog;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final class StudentRequestMiddleware extends ErrorHandlerMiddleware
{
    private const CSRF_REJECTED = 'X-MedUC-CSRF-Rejected';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $log = new StudentRequestLog();
        $request = $request->withAttribute(StudentRequestLog::ATTRIBUTE, $log);
        $response = parent::process($request, $handler);
        $log->finish($request, $response->getStatusCode(), $this->jsonFailureStatus($response));

        return $response->withHeader(StudentRequestLog::HEADER, $log->id());
    }

    public function handleException(Throwable $exception, ServerRequestInterface $request): ResponseInterface
    {
        $log = StudentRequestLog::forRequest($request);
        if ($log) {
            $log->recordException($request, $exception);
        }

        if ($exception instanceof InvalidCsrfTokenException && (
            strcasecmp($request->getHeaderLine('X-Requested-With'), 'XMLHttpRequest') === 0
            || stripos($request->getHeaderLine('Accept'), 'application/json') !== false
        )) {
            // This rejection happened before the action ran. Preserve Cake's invalid-cookie expiry header.
            $response = new Response(['status' => 403, 'type' => 'application/json']);
            foreach ($exception->responseHeader() ?? [] as $name => $value) {
                $response = $response->withHeader($name, $value);
            }

            return $response->withHeader('Cache-Control', 'private, no-store')
                ->withHeader(self::CSRF_REJECTED, '1')
                ->withStringBody(json_encode([
                    'code' => 'error',
                    'status' => 403,
                    'message' => 'Phiên bảo mật đã thay đổi. Bạn tải lại trang rồi thử lại nhé.',
                ], JSON_UNESCAPED_UNICODE));
        }

        return parent::handleException($exception, $request);
    }

    private function jsonFailureStatus(ResponseInterface $response): ?int
    {
        if ($response->getStatusCode() >= 400 || stripos($response->getHeaderLine('Content-Type'), 'application/json') !== 0) {
            return null;
        }
        $body = $response->getBody();
        $size = $body->getSize();
        if (!$body->isSeekable() || $size === null || $size > 4096) {
            return null;
        }

        try {
            $position = $body->tell();
            try {
                $body->rewind();
                $result = json_decode($body->getContents(), true);
                if (($result['code'] ?? null) === 'error') {
                    return (int)($result['status'] ?? $response->getStatusCode());
                }
            } finally {
                $body->seek($position);
            }
        } catch (Throwable $error) {
            // Leave the response alone when the stream is unavailable.
        }

        return null;
    }
}
