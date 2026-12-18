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
    private const LIFETIME = 30 * 86400;

    public static function resume(ServerRequest $request): void
    {
        if (!$request->is('ssl')) {
            return;
        }

        $session = $request->getSession();
        $tokenHash = self::tokenHash($request);
        if ($session->check(MEMBER)) {
            // Enroll sessions that were already signed in when remembering was enabled.
            if ($request->is('get') && $tokenHash === null && !$session->check(self::ISSUED)) {
                self::remember($request);
            }
            return;
        }

        if ($tokenHash === null || $session->check('Meduc.GoogleProfile')) {
            return;
        }

        try {
            $db = ConnectionManager::get('default');
            $token = $db->execute(
                'SELECT t.account_id, t.credential_hash, a.customer_id
                 FROM member_remember_tokens t
                 JOIN customers_account a ON a.id = t.account_id AND a.status = 1 AND a.deleted = 0
                 WHERE t.token_hash = ? AND t.expires_at > ?',
                [$tokenHash, time()]
            )->fetch('assoc');
            if (!$token) {
                return;
            }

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
            $session->write(self::ISSUED, true);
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
            $expires = $now + self::LIFETIME;
            $db->transactional(static function ($db) use ($tokenHash, $previousHash, $accountId, $account, $now, $expires) {
                $db->insert(self::TABLE, [
                    'token_hash' => $tokenHash,
                    'credential_hash' => self::credentialHash((string)$account['password']),
                    'account_id' => $accountId,
                    'expires_at' => $expires,
                ]);
                if ($previousHash !== null) {
                    $db->delete(self::TABLE, ['token_hash' => $previousHash]);
                }
                $db->execute('DELETE FROM member_remember_tokens WHERE expires_at <= ? ORDER BY expires_at LIMIT 100', [$now]);
            });

            if (self::setCookie($token, $expires)) {
                $session->write(self::ISSUED, true);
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

    private static function tokenHash(ServerRequest $request): ?string
    {
        $token = $request->getCookie(self::COOKIE);
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? hash('sha256', $token) : null;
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
