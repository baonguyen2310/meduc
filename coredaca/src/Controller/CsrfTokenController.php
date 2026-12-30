<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Controller\Controller;
use Cake\Http\Response;

final class CsrfTokenController extends Controller
{
    public function current(): Response
    {
        $request = $this->getRequest();
        $response = $this->getResponse()
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->withHeader('X-Content-Type-Options', 'nosniff');

        $site = $request->getHeaderLine('Sec-Fetch-Site');
        $origin = $request->getHeaderLine('Origin');
        $uri = $request->getUri();
        if (strcasecmp($request->getHeaderLine('X-Requested-With'), 'XMLHttpRequest') !== 0
            || ($site !== '' && $site !== 'same-origin')
            || ($origin !== '' && $origin !== $uri->getScheme() . '://' . $uri->getAuthority())) {
            return $response->withStatus(403);
        }

        // The existing Cake middleware reads or issues this token and sets its paired cookie.
        $token = $request->getAttribute('csrfToken');
        if (!is_string($token) || $token === '') {
            return $response->withStatus(503);
        }

        return $response->withType('application/json')->withStringBody(json_encode(['token' => $token]));
    }
}
