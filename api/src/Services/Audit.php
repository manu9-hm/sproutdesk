<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use SproutDesk\Clock;
use SproutDesk\Database;

/** Who did what, for the actions a centre may have to explain later. */
final class Audit
{
    public function __construct(private readonly Database $db, private readonly Clock $clock) {}

    public function record(int $userId, string $action, int $subjectId): void
    {
        $this->db->insert('audit_log', [
            'user_id' => $userId,
            'action' => $action,
            'subject_id' => $subjectId,
            'created_at' => $this->clock->timestamp(),
        ]);
    }
}
