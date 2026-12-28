<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Log\StudentRequestLog;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final class StudentRequestMiddleware extends ErrorHandlerMiddleware
{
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
