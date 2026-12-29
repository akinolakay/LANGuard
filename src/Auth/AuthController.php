<?php
declare(strict_types=1);

namespace LANGuard\Auth;

use LANGuard\Http\Request;
use LANGuard\Http\Response;
use PDO;
use RuntimeException;
use Throwable;

final class AuthController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function csrf(Request $request): Response
    {
        $this->startSession();
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return Response::json(['csrf_token' => $_SESSION['csrf_token']]);
    }

    public function login(Request $request): Response
    {
        $this->startSession();
        if (!$this->validCsrf($request)) {
            return Response::json(['error' => 'csrf_failed'], 419);
        }

        $body = $request->jsonBody();
        $username = $body['username'] ?? null;
        $password = $body['password'] ?? null;
        if (!is_string($username) || !is_string($password) || trim($username) === ''
            || strlen($username) > 256 || strlen($password) > 1024) {
            return Response::json(['error' => 'invalid_request'], 400);
        }
        if (!in_array('argon2id', password_algos(), true)) {
            return Response::json(['error' => 'password_hash_unavailable'], 503);
        }

        $clientAddress = $request->clientAddress();
        if ($clientAddress === null) {
            return Response::json(['error' => 'client_address_unavailable'], 400);
        }

        try {
            $result = $this->authenticate(trim($username), $password, $clientAddress);
        } catch (Throwable) {
            return Response::json(['error' => 'authentication_unavailable'], 503);
        }

        if ($result['status'] === 'rate_limited') {
            return Response::json(['error' => 'too_many_attempts'], 429);
        }
        if ($result['status'] !== 'ok') {
            return Response::json(['error' => 'invalid_credentials'], 401);
        }

        if (!session_regenerate_id(true)) {
            $this->destroySession();
            return Response::json(['error' => 'session_unavailable'], 503);
        }
        $_SESSION['user_id'] = $result['user_id'];
        $_SESSION['authenticated_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['last_regenerated'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        return Response::json([
            'authenticated' => true,
            'password_change_required' => $result['must_change_password'],
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    public function session(Request $request): Response
    {
        $this->startSession();
        $user = $this->currentUser();
        if ($user === null) {
            return Response::json(['error' => 'unauthenticated'], 401);
        }

        $rolesQuery = $this->pdo->prepare(
            "SELECT r.role_key FROM languard.roles r
             JOIN languard.user_role_grants g ON g.role_id = r.role_id
             WHERE g.user_id = :user_id AND (g.expires_at IS NULL OR g.expires_at > CURRENT_TIMESTAMP)
             ORDER BY r.role_key"
        );
        $rolesQuery->execute(['user_id' => $user['user_id']]);
        $_SESSION['last_activity'] = time();
        $this->rotateSessionIfDue();

        return Response::json([
            'authenticated' => true,
            'user' => [
                'user_id' => $user['user_id'],
                'username' => $user['username'],
                'display_name' => $user['display_name'],
            ],
            'roles' => array_column($rolesQuery->fetchAll(), 'role_key'),
            'password_change_required' => $user['must_change_password'],
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    public function changePassword(Request $request): Response
    {
        $this->startSession();
        if (!$this->validCsrf($request)) {
            return Response::json(['error' => 'csrf_failed'], 419);
        }
        $user = $this->currentUser();
        if ($user === null) {
            return Response::json(['error' => 'unauthenticated'], 401);
        }

        $body = $request->jsonBody();
        $currentPassword = $body['current_password'] ?? null;
        $newPassword = $body['new_password'] ?? null;
        if (!is_string($currentPassword) || !is_string($newPassword)
            || strlen($currentPassword) > 1024 || strlen($newPassword) < 14 || strlen($newPassword) > 1024
            || preg_match('/[\x00-\x1F\x7F]/', $newPassword) === 1) {
            return Response::json(['error' => 'invalid_request'], 400);
        }
        if (!in_array('argon2id', password_algos(), true)) {
            return Response::json(['error' => 'password_hash_unavailable'], 503);
        }

        $this->pdo->beginTransaction();
        try {
            $query = $this->pdo->prepare(
                'SELECT password_hash FROM languard.users WHERE user_id = :user_id AND account_status = \'active\' FOR UPDATE'
            );
            $query->execute(['user_id' => $user['user_id']]);
            $passwordHash = $query->fetchColumn();
            if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
                $this->pdo->rollBack();
                return Response::json(['error' => 'current_password_incorrect'], 400);
            }
            if (password_verify($newPassword, $passwordHash)) {
                $this->pdo->rollBack();
                return Response::json(['error' => 'new_password_must_differ'], 400);
            }

            $newHash = password_hash($newPassword, PASSWORD_ARGON2ID);
            if (!is_string($newHash)) {
                throw new RuntimeException('Password hashing failed.');
            }
            $update = $this->pdo->prepare(
                'UPDATE languard.users SET password_hash = :password_hash, must_change_password = FALSE,
                 failed_login_count = 0, locked_until = NULL, password_changed_at = CURRENT_TIMESTAMP,
                 updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id'
            );
            $update->execute(['password_hash' => $newHash, 'user_id' => $user['user_id']]);
            $this->writeAudit($user['user_id'], 'iam.password_changed', 'success');
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return Response::json(['error' => 'password_change_unavailable'], 503);
        }

        $_SESSION['last_activity'] = time();
        if (!session_regenerate_id(true)) {
            $this->destroySession();
            return Response::json(['error' => 'session_unavailable'], 503);
        }
        $_SESSION['last_regenerated'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return Response::json(['password_changed' => true, 'csrf_token' => $_SESSION['csrf_token']]);
    }

    public function logout(Request $request): Response
    {
        $this->startSession();
        if (!$this->validCsrf($request)) {
            return Response::json(['error' => 'csrf_failed'], 419);
        }

        if (isset($_SESSION['user_id']) && is_string($_SESSION['user_id'])) {
            try {
                $this->writeAudit($_SESSION['user_id'], 'iam.logout', 'success');
            } catch (Throwable) {
                return Response::json(['error' => 'logout_unavailable'], 503);
            }
        }
        $this->destroySession();

        return Response::json(['authenticated' => false]);
    }

    /** @return array{status: string, user_id?: string, must_change_password?: bool} */
    private function authenticate(string $username, string $password, string $clientAddress): array
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare("SELECT pg_advisory_xact_lock(hashtext(:lock_key))");
            $lock->execute(['lock_key' => 'languard:auth-rate:' . $clientAddress]);
            $rateQuery = $this->pdo->prepare(
                "SELECT count(*) FROM languard.auth_login_attempts
                 WHERE client_ip = CAST(:client_ip AS inet)
                   AND attempted_at >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'"
            );
            $purge = $this->pdo->prepare(
                "DELETE FROM languard.auth_login_attempts
                 WHERE attempted_at < CURRENT_TIMESTAMP - INTERVAL '1 hour'"
            );
            $purge->execute();
            $rateQuery->execute(['client_ip' => $clientAddress]);
            if ((int) $rateQuery->fetchColumn() >= 20) {
                $this->pdo->rollBack();
                return ['status' => 'rate_limited'];
            }

            $userQuery = $this->pdo->prepare(
                "SELECT user_id, username, password_hash, must_change_password, account_status,
                        (locked_until IS NOT NULL AND locked_until > CURRENT_TIMESTAMP) AS is_locked
                 FROM languard.users WHERE lower(username) = lower(:username) FOR UPDATE"
            );
            $userQuery->execute(['username' => $username]);
            $user = $userQuery->fetch();
            $dummyHash = self::dummyPasswordHash();
            $passwordMatches = password_verify($password, is_array($user) ? $user['password_hash'] : $dummyHash);
            $isLocked = is_array($user) && in_array($user['is_locked'], [true, 1, '1', 't'], true);
            $success = is_array($user) && $user['account_status'] === 'active' && !$isLocked && $passwordMatches;

            $attempt = $this->pdo->prepare(
                'INSERT INTO languard.auth_login_attempts (attempt_id, client_ip, succeeded)
                 VALUES (:attempt_id, CAST(:client_ip AS inet), :succeeded)'
            );
            $attempt->execute([
                'attempt_id' => self::uuidV4(),
                'client_ip' => $clientAddress,
                'succeeded' => $success,
            ]);

            if (is_array($user)) {
                if ($success) {
                    $reset = $this->pdo->prepare(
                        'UPDATE languard.users SET failed_login_count = 0, locked_until = NULL,
                         updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id'
                    );
                    $reset->execute(['user_id' => $user['user_id']]);
                    $this->writeAudit($user['user_id'], 'iam.login_succeeded', 'success');
                } elseif (!$isLocked && $user['account_status'] === 'active') {
                    $failure = $this->pdo->prepare(
                        "UPDATE languard.users SET failed_login_count = failed_login_count + 1,
                         locked_until = CASE WHEN failed_login_count + 1 >= 5
                             THEN CURRENT_TIMESTAMP + INTERVAL '15 minutes' ELSE locked_until END,
                         updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id"
                    );
                    $failure->execute(['user_id' => $user['user_id']]);
                    $this->writeAudit($user['user_id'], 'iam.login_failed', 'failure');
                } else {
                    $this->writeAudit($user['user_id'], 'iam.login_failed', 'failure');
                }
            } else {
                $this->writeAudit(null, 'iam.login_failed', 'failure');
            }

            $this->pdo->commit();
            return $success
                ? ['status' => 'ok', 'user_id' => $user['user_id'], 'must_change_password' => (bool) $user['must_change_password']]
                : ['status' => 'invalid'];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function currentUser(): ?array
    {
        $userId = $_SESSION['user_id'] ?? null;
        $lastActivity = $_SESSION['last_activity'] ?? null;
        if (!is_string($userId) || !is_int($lastActivity) || time() - $lastActivity > 1800) {
            $this->destroySession();
            return null;
        }

        $query = $this->pdo->prepare(
            "SELECT user_id, username, display_name, must_change_password,
                    (locked_until IS NOT NULL AND locked_until > CURRENT_TIMESTAMP) AS is_locked
             FROM languard.users WHERE user_id = :user_id AND account_status = 'active'"
        );
        $query->execute(['user_id' => $userId]);
        $user = $query->fetch();
        if (!is_array($user) || in_array($user['is_locked'] ?? false, [true, 1, '1', 't'], true)) {
            $this->destroySession();
            return null;
        }
        $user['must_change_password'] = in_array($user['must_change_password'], [true, 1, '1', 't'], true);

        return $user;
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '1800');
        session_name('LANGuardSession');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new RuntimeException('Could not start a session.');
        }
    }

    private function validCsrf(Request $request): bool
    {
        $expected = $_SESSION['csrf_token'] ?? null;
        $provided = $request->header('X-CSRF-Token');

        return is_string($expected) && is_string($provided) && hash_equals($expected, $provided);
    }

    private function rotateSessionIfDue(): void
    {
        $lastRegenerated = $_SESSION['last_regenerated'] ?? 0;
        if (!is_int($lastRegenerated) || time() - $lastRegenerated > 900) {
            if (!session_regenerate_id(true)) {
                $this->destroySession();
                throw new RuntimeException('Could not rotate the session identifier.');
            }
            $_SESSION['last_regenerated'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    private function destroySession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Strict',
        ]);
        session_destroy();
    }

    private function writeAudit(?string $userId, string $eventType, string $outcome): void
    {
        $query = $this->pdo->prepare(
            'INSERT INTO languard.audit_events (event_id, actor_id, event_type, outcome)
             VALUES (:event_id, :actor_id, :event_type, :outcome)'
        );
        $query->execute([
            'event_id' => self::uuidV4(),
            'actor_id' => $userId,
            'event_type' => $eventType,
            'outcome' => $outcome,
        ]);
    }

    private static function dummyPasswordHash(): string
    {
        static $hash = null;
        if (!is_string($hash)) {
            $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_ARGON2ID);
            if (!is_string($hash)) {
                throw new RuntimeException('Password hashing is unavailable.');
            }
        }

        return $hash;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4),
            substr($hex, 16, 4), substr($hex, 20));
    }
}
