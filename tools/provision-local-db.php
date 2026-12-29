<?php
declare(strict_types=1);

$adminPassword = getenv('LANGUARD_LOCAL_PG_ADMIN_PASSWORD');
$mode = $argv[1] ?? 'create';
if ($adminPassword === false || $adminPassword === '') {
    fwrite(STDERR, "Local PostgreSQL admin password was not supplied.\n");
    exit(2);
}

try {
    $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=postgres', 'postgres', $adminPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    if ($mode === 'create') {
        $runtimePassword = getenv('LANGUARD_DATABASE_PASSWORD');
        $migrationPassword = getenv('LANGUARD_MIGRATION_DATABASE_PASSWORD');
        if ($runtimePassword === false || $migrationPassword === false) {
            throw new RuntimeException('Generated application credentials are missing.');
        }

        foreach ([
            'languard_migrator' => $migrationPassword,
            'languard_runtime' => $runtimePassword,
        ] as $role => $password) {
            $quotedPassword = $pdo->quote($password);
            if (!is_string($quotedPassword)) {
                throw new RuntimeException('Could not quote a database credential.');
            }
            $exists = $pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname = :role');
            $exists->execute(['role' => $role]);
            if ($exists->fetchColumn() === false) {
                $pdo->exec("CREATE ROLE {$role} LOGIN PASSWORD {$quotedPassword}");
            } else {
                $pdo->exec("ALTER ROLE {$role} LOGIN PASSWORD {$quotedPassword}");
            }
        }

        $databaseExists = $pdo->query("SELECT 1 FROM pg_database WHERE datname = 'languard'")->fetchColumn();
        if ($databaseExists === false) {
            $pdo->exec('CREATE DATABASE languard OWNER languard_migrator');
        }
        $pdo->exec('REVOKE ALL ON DATABASE languard FROM PUBLIC');
        $pdo->exec('GRANT CONNECT ON DATABASE languard TO languard_migrator, languard_runtime');
    } elseif ($mode === 'grant-runtime') {
        $pdo = new PDO('pgsql:host=127.0.0.1;port=5432;dbname=languard', 'postgres', $adminPassword, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('GRANT USAGE ON SCHEMA languard TO languard_runtime');
        $pdo->exec('GRANT SELECT, INSERT, UPDATE ON languard.users TO languard_runtime');
        $pdo->exec('GRANT SELECT ON languard.roles, languard.permissions, languard.role_permissions TO languard_runtime');
        $pdo->exec('GRANT SELECT, INSERT ON languard.user_role_grants TO languard_runtime');
        $pdo->exec('GRANT SELECT, INSERT ON languard.audit_events TO languard_runtime');
        $pdo->exec('GRANT SELECT, INSERT, DELETE ON languard.auth_login_attempts TO languard_runtime');
    } else {
        throw new RuntimeException('Unknown local database provisioning mode.');
    }

    fwrite(STDOUT, $mode === 'create' ? "Local database and roles are ready.\n" : "Runtime grants are ready.\n");
} catch (Throwable) {
    fwrite(STDERR, "Local PostgreSQL setup failed. Check the server, password, and migration state.\n");
    exit(1);
}
