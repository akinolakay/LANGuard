<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = getenv('LANGUARD_MIGRATION_DATABASE_DSN');
$user = getenv('LANGUARD_MIGRATION_DATABASE_USER');
$password = getenv('LANGUARD_MIGRATION_DATABASE_PASSWORD');

if ($dsn === false || trim($dsn) === '' || $user === false || trim($user) === '') {
    fwrite(STDERR, "Migration database configuration is incomplete.\n");
    exit(2);
}

try {
    $pdo = new PDO($dsn, $user, $password === false ? '' : $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->query("SELECT pg_advisory_lock(hashtext('languard:migrations'))");
    try {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS public.schema_migrations (
                migration_id TEXT PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);

        $migrationDirectory = dirname(__DIR__) . '/database/migrations';
        $files = glob($migrationDirectory . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        foreach ($files as $file) {
            $migrationId = basename($file, '.sql');
            if (preg_match('/^\d{14}_[a-z0-9_]+$/', $migrationId) !== 1) {
                throw new RuntimeException("Invalid migration filename: {$migrationId}");
            }

            $sql = file_get_contents($file);
            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException("Migration is empty or unreadable: {$migrationId}");
            }
            $checksum = hash('sha256', $sql);

            $lookup = $pdo->prepare('SELECT checksum FROM public.schema_migrations WHERE migration_id = :id');
            $lookup->execute(['id' => $migrationId]);
            $appliedChecksum = $lookup->fetchColumn();
            if (is_string($appliedChecksum)) {
                if (!hash_equals(trim($appliedChecksum), $checksum)) {
                    throw new RuntimeException("Applied migration checksum differs: {$migrationId}");
                }
                fwrite(STDOUT, "Already applied: {$migrationId}\n");
                continue;
            }

            $pdo->beginTransaction();
            try {
                $pdo->exec($sql);
                $record = $pdo->prepare(
                    'INSERT INTO public.schema_migrations (migration_id, checksum) VALUES (:id, :checksum)'
                );
                $record->execute(['id' => $migrationId, 'checksum' => $checksum]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            fwrite(STDOUT, "Applied: {$migrationId}\n");
        }

        if ($files === []) {
            fwrite(STDOUT, "No migrations found.\n");
        }
    } finally {
        $pdo->query("SELECT pg_advisory_unlock(hashtext('languard:migrations'))");
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Migration failed: " . $exception->getMessage() . "\n");
    exit(1);
}
