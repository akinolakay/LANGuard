<?php
declare(strict_types=1);

namespace LANGuard\Audit;

use LANGuard\Auth\Authorization;
use LANGuard\Http\Request;
use LANGuard\Http\Response;
use PDO;

final class AuditEventsController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function index(Request $request): Response
    {
        $denial = (new Authorization($this->pdo))->requirePermission('audit.read');
        if ($denial !== null) {
            return $denial;
        }

        $limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 100) {
            return Response::json(['error' => 'invalid_limit'], 400);
        }

        $query = $this->pdo->prepare(
            'SELECT event_id, occurred_at, actor_id, event_type, resource_type, resource_id,
                    request_id, outcome
             FROM languard.audit_events
             ORDER BY occurred_at DESC, event_id DESC
             LIMIT :limit'
        );
        $query->bindValue('limit', $limit, PDO::PARAM_INT);
        $query->execute();

        return Response::json(['events' => $query->fetchAll()]);
    }
}
