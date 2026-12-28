<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;

final class MemberRemember
{
    private const COOKIE = '__Host-meduc-member';
    private const ISSUED = 'Meduc.MemberRememberIssued';
    private const TABLE = 'member_remember_tokens';
    private const COOKIE_LIFETIME = 400 * 86400;
    private const COOKIE_RENEWAL_INTERVAL = 86400;

    public static function resume(ServerRequest $request): void
    {
        if (!$request->is('ssl')) {
            return;
        }

        $session = $request->getSession();
        $member = $session->read(MEMBER);
        $issued = $session->read(self::ISSUED);
        $cookie = self::readToken($request);
        if ($cookie === null) {
            if ($member && $request->is('get') && !is_int($issued)) {
                self::remember($request);
            }
            return;
        }

        $now = time();
        if (($member && is_int($issued) && $issued > $now - self::COOKIE_RENEWAL_INTERVAL)
            || $session->check('Meduc.GoogleProfile')) {
            return;
        }

        try {
            $db = ConnectionManager::get('default');
            $tokenHash = hash('sha256', $cookie);
            $token = self::validToken($tokenHash, $now);
            if (!$token) {
                return;
            }

            if ($member) {
                if ((int)($member['account_id'] ?? 0) !== (int)$token['account_id']
                    || (int)($member['customer_id'] ?? 0) !== (int)$token['customer_id']) {
                    return;
                }
            } else {
                $customers = TableRegistry::get('Customers');
                $detail = $customers->getDetailCustomer((int)$token['customer_id'], [
                    'get_account' => true,
                    'get_default_address' => true,
                ]);
                $account = $detail['Account'] ?? [];
                if ((int)($detail['status'] ?? 0) !== 1
                    || (int)($account['id'] ?? 0) !== (int)$token['account_id']
                    || (int)($account['status'] ?? 0) !== 1
                    || (int)($account['deleted'] ?? 1) !== 0
                    || !hash_equals($token['credential_hash'], self::credentialHash((string)($account['password'] ?? '')))) {
                    return;
                }

                $session->renew();
                $session->write(MEMBER, $customers->formatDataCustomerDetail($detail));
            }

            if (self::setCookie($cookie, $now + self::COOKIE_LIFETIME)) {
                // Upgrade valid 30-day tokens as their browsers receive the new cookie.
                $previousExpiry = (int)$token['expires_at'];
                if ($previousExpiry > 0) {
                    $db->update(self::TABLE, ['expires_at' => 0], [
                        'token_hash' => $tokenHash, 'expires_at' => $previousExpiry,
                    ]);
                }
                $session->write(self::ISSUED, $now);
            }
        } catch (\Throwable $e) {
            Log::error('Unable to restore a remembered member login.');
        }
    }

    public static function remember(ServerRequest $request): void
    {
        if (!$request->is('ssl')) {
            return;
        }

        $session = $request->getSession();
        $member = $session->read(MEMBER) ?: [];
        $accountId = (int)($member['account_id'] ?? 0);
        $customerId = (int)($member['customer_id'] ?? 0);
        if (!$accountId || !$customerId) {
            return;
        }

        try {
            $db = ConnectionManager::get('default');
            $account = $db->execute(
                'SELECT a.password
                 FROM customers_account a
                 JOIN customers c ON c.id = a.customer_id AND c.status = 1 AND c.deleted = 0
                 WHERE a.id = ? AND c.id = ? AND a.status = 1 AND a.deleted = 0',
                [$accountId, $customerId]
            )->fetch('assoc');
            if (!$account) {
                return;
            }

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $previousHash = self::tokenHash($request);
            $now = time();
            $db->transactional(static function ($db) use ($tokenHash, $previousHash, $accountId, $account, $now) {
                $db->insert(self::TABLE, [
                    'token_hash' => $tokenHash,
                    'credential_hash' => self::credentialHash((string)$account['password']),
                    'account_id' => $accountId,
                    'expires_at' => 0,
                ]);
                if ($previousHash !== null) {
                    $db->delete(self::TABLE, ['token_hash' => $previousHash]);
                }
                $db->execute('DELETE FROM member_remember_tokens WHERE expires_at > 0 AND expires_at <= ? ORDER BY expires_at LIMIT 100', [$now]);
            });

            if (self::setCookie($token, $now + self::COOKIE_LIFETIME)) {
                $session->write(self::ISSUED, $now);
            } else {
                $db->delete(self::TABLE, ['token_hash' => $tokenHash]);
            }
        } catch (\Throwable $e) {
            Log::error('Unable to remember a member login.');
        }
    }

    public static function forget(ServerRequest $request): void
    {
        $tokenHash = self::tokenHash($request);
        if ($tokenHash !== null) {
            try {
                ConnectionManager::get('default')->delete(self::TABLE, ['token_hash' => $tokenHash]);
            } catch (\Throwable $e) {
                Log::error('Unable to revoke a remembered member login.');
            }
            self::setCookie('', 1);
        }
        $request->getSession()->delete(self::ISSUED);
    }

    /** Identify a valid remembered login before the controller runs, without restoring the session. */
    public static function rememberedCustomerId(ServerRequest $request): ?int
    {
        $hash = $request->is('ssl') ? self::tokenHash($request) : null;
        $token = $hash !== null ? self::validToken($hash, time()) : null;
        return $token ? (int)$token['customer_id'] : null;
    }

    private static function validToken(string $tokenHash, int $now): ?array
    {
        $token = ConnectionManager::get('default')->execute(
            'SELECT t.account_id, t.credential_hash, t.expires_at, a.customer_id, a.password
             FROM member_remember_tokens t
             JOIN customers_account a ON a.id = t.account_id AND a.status = 1 AND a.deleted = 0
             JOIN customers c ON c.id = a.customer_id AND c.status = 1 AND c.deleted = 0
             WHERE t.token_hash = ? AND (t.expires_at = 0 OR t.expires_at > ?)',
            [$tokenHash, $now]
        )->fetch('assoc');
        if (!$token || !hash_equals($token['credential_hash'], self::credentialHash((string)$token['password']))) {
            return null;
        }
        return $token;
    }

    private static function tokenHash(ServerRequest $request): ?string
    {
        $token = self::readToken($request);
        return $token === null ? null : hash('sha256', $token);
    }

    private static function readToken(ServerRequest $request): ?string
    {
        $token = $request->getCookie(self::COOKIE);
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : null;
    }

    private static function credentialHash(string $passwordHash): string
    {
        return hash_hmac('sha256', $passwordHash, Security::getSalt());
    }

    private static function setCookie(string $value, int $expires): bool
    {
        // Member JSON actions write their output directly, so use the PHP cookie header.
        return setcookie(self::COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
