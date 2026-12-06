<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Database;
use App\Support\Logger;
use Throwable;

/** Append-only audit trail of security-relevant and administrative actions. */
final class AuditLogger
{
    public static function record(Database $db, ?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        try {
            $db->run(
                'INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                [$userId, $action, $entityType, $entityId, $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null,
                 substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45)]
            );
        } catch (Throwable $e) {
            // Auditing must never break the action itself, but the failure is logged.
            Logger::error('Audit log write failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
