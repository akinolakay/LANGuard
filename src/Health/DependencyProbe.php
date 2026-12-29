<?php
declare(strict_types=1);

namespace LANGuard\Health;

use PDO;
use Throwable;

final class DependencyProbe
{
    /** @return array<string, array{status: string, detail?: string}> */
    public function checkConfiguredDependencies(): array
    {
        $checks = [];

        $dsn = getenv('LANGUARD_DATABASE_DSN');
        if ($dsn === false || trim($dsn) === '') {
            $checks['postgresql'] = ['status' => 'not_configured'];
        } else {
            try {
                $user = getenv('LANGUARD_DATABASE_USER');
                $password = getenv('LANGUARD_DATABASE_PASSWORD');
                $pdo = new PDO($dsn, $user === false ? '' : $user, $password === false ? '' : $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 2,
                ]);
                $pdo->query('SELECT 1')->fetchColumn();
                $checks['postgresql'] = ['status' => 'ok'];
            } catch (Throwable) {
                $checks['postgresql'] = ['status' => 'unavailable'];
            }
        }

        $redisHost = getenv('LANGUARD_REDIS_HOST');
        $redisPort = getenv('LANGUARD_REDIS_PORT');
        if ($redisHost === false || trim($redisHost) === '') {
            $checks['redis'] = ['status' => 'not_configured'];
        } else {
            $port = $redisPort === false || $redisPort === '' ? 6379 : filter_var($redisPort, FILTER_VALIDATE_INT);
            if ($port === false || $port < 1 || $port > 65535) {
                $checks['redis'] = ['status' => 'invalid_configuration'];
            } else {
                $socket = @stream_socket_client("tcp://{$redisHost}:{$port}", $errorCode, $errorMessage, 2);
                if ($socket === false) {
                    $checks['redis'] = ['status' => 'unavailable'];
                } else {
                    stream_set_timeout($socket, 2);
                    fwrite($socket, "*1\r\n" . '$4' . "\r\nPING\r\n");
                    $reply = fgets($socket);
                    fclose($socket);
                    $checks['redis'] = $reply === "+PONG\r\n" ? ['status' => 'ok'] : ['status' => 'unavailable'];
                }
            }
        }

        return $checks;
    }
}
