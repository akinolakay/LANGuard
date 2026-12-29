<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function generateUuidV4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);

    return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4),
        substr($hex, 16, 4), substr($hex, 20));
}

if (!function_exists('stream_isatty') || stream_isatty(STDIN)) {
    fwrite(STDERR, "Provide the initial password through a protected non-interactive stdin pipe.\n");
    exit(2);
}

$username = $argv[1] ?? '';
$displayName = $argv[2] ?? '';
if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/', $username) !== 1 || trim($displayName) === '') {
    fwrite(STDERR, "Usage: php bin/bootstrap-admin.php <username> <display-name> < password-from-protected-pipe\n");
    exit(2);
}

$password = rtrim((string) stream_get_contents(STDIN), "\r\n");
if (strlen($password) < 14 || strlen($password) > 1024 || preg_match('/[\x00-\x1F\x7F]/', $password) === 1) {
    fwrite(STDERR, "The bootstrap password must be 14 to 1024 bytes and contain no control characters.\n");
    exit(2);
}
if (!in_array('argon2id', password_algos(), true)) {
    fwrite(STDERR, "This PHP build does not provide Argon2id password hashing.\n");
    exit(2);
}

$dsn = getenv('LANGUARD_DATABASE_DSN');
$dbUser = getenv('LANGUARD_DATABASE_USER');
$dbPassword = getenv('LANGUARD_DATABASE_PASSWORD');
if ($dsn === false || trim($dsn) === '' || $dbUser === false || trim($dbUser) === '') {
    fwrite(STDERR, "Application database configuration is incomplete.\n");
    exit(2);
}

try {
    $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
    if (!is_string($passwordHash)) {
        throw new RuntimeException('Password hashing failed.');
    }
    if (function_exists('sodium_memzero')) {
        sodium_memzero($password);
    }
    unset($password);

    $pdo = new PDO($dsn, $dbUser, $dbPassword === false ? '' : $dbPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->beginTransaction();
    try {
        $pdo->query("SELECT pg_advisory_xact_lock(hashtext('languard:initial-admin-bootstrap'))");
        $userCount = (int) $pdo->query('SELECT count(*) FROM languard.users')->fetchColumn();
        if ($userCount !== 0) {
            throw new RuntimeException('Initial administrator bootstrap is only allowed before the first user exists.');
        }

        $userId = generateUuidV4();
        $insertUser = $pdo->prepare(
            "INSERT INTO languard.users (user_id, username, display_name, password_hash, must_change_password, password_changed_at)
             VALUES (:user_id, :username, :display_name, :password_hash, TRUE, CURRENT_TIMESTAMP)"
        );
        $insertUser->execute([
            'user_id' => $userId,
            'username' => $username,
            'display_name' => $displayName,
            'password_hash' => $passwordHash,
        ]);

        $roleId = '00000000-0000-4000-8000-000000000001';
        $grant = $pdo->prepare(
            'INSERT INTO languard.user_role_grants (user_id, role_id) VALUES (:user_id, :role_id)'
        );
        $grant->execute(['user_id' => $userId, 'role_id' => $roleId]);

        $audit = $pdo->prepare(
            "INSERT INTO languard.audit_events (event_id, event_type, resource_type, resource_id, outcome, details)
             VALUES (:event_id, 'iam.initial_admin_bootstrapped', 'user', :resource_id, 'success', CAST(:details AS jsonb))"
        );
        $audit->execute([
            'event_id' => generateUuidV4(),
            'resource_id' => $userId,
            'details' => json_encode(['username' => $username], JSON_THROW_ON_ERROR),
        ]);

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    fwrite(STDOUT, "Initial Platform Super Administrator created and flagged for password change at first sign-in.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Administrator bootstrap failed: " . $exception->getMessage() . "\n");
    exit(1);
}
