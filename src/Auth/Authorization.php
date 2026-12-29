<?php
declare(strict_types=1);

namespace LANGuard\Auth;

use LANGuard\Http\Response;
use PDO;
use RuntimeException;

final class Authorization
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function requirePermission(string $permission): ?Response
    {
        $this->startSession();
        $userId = $_SESSION['user_id'] ?? null;
        $lastActivity = $_SESSION['last_activity'] ?? null;
        if (!is_string($userId) || !is_int($lastActivity) || time() - $lastActivity > 1800) {
            $this->destroySession();
            return Response::json(['error' => 'unauthenticated'], 401);
        }

        $userQuery = $this->pdo->prepare(
            "SELECT must_change_password,
                    (locked_until IS NOT NULL AND locked_until > CURRENT_TIMESTAMP) AS is_locked
             FROM languard.users WHERE user_id = :user_id AND account_status = 'active'"
        );
        $userQuery->execute(['user_id' => $userId]);
        $user = $userQuery->fetch();
        if (!is_array($user) || in_array($user['is_locked'], [true, 1, '1', 't'], true)) {
            $this->destroySession();
            return Response::json(['error' => 'unauthenticated'], 401);
        }
        if (in_array($user['must_change_password'], [true, 1, '1', 't'], true)) {
            $_SESSION['last_activity'] = time();
            return Response::json(['error' => 'password_change_required'], 403);
        }

        $permissionQuery = $this->pdo->prepare(
            "SELECT EXISTS (
                SELECT 1
                FROM languard.user_role_grants g
                JOIN languard.role_permissions rp ON rp.role_id = g.role_id
                JOIN languard.permissions p ON p.permission_id = rp.permission_id
                WHERE g.user_id = :user_id
                  AND p.permission_key = :permission
                  AND (g.expires_at IS NULL OR g.expires_at > CURRENT_TIMESTAMP)
            )"
        );
        $permissionQuery->execute(['user_id' => $userId, 'permission' => $permission]);
        if (!in_array($permissionQuery->fetchColumn(), [true, 1, '1', 't'], true)) {
            return Response::json(['error' => 'forbidden'], 403);
        }

        $_SESSION['last_activity'] = time();
        $lastRegenerated = $_SESSION['last_regenerated'] ?? 0;
        if (!is_int($lastRegenerated) || time() - $lastRegenerated > 900) {
            if (!session_regenerate_id(true)) {
                $this->destroySession();
                return Response::json(['error' => 'session_unavailable'], 503);
            }
            $_SESSION['last_regenerated'] = time();
        }
        return null;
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
}
