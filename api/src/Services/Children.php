<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;

final class Children
{
    public function __construct(
        private readonly Database $db,
        private readonly Clock $clock,
        private readonly Audit $audit,
    ) {}

    /**
     * The one place that decides whose children a user can see: admins see all,
     * teachers see their classrooms, parents see their own.
     *
     * @return array{0: string, 1: int[]} SQL condition on alias "c", and its parameters
     */
    public static function visibleTo(array $user): array
    {
        return match ($user['role']) {
            'admin' => ['1 = 1', []],
            'teacher' => ['c.classroom_id IN (SELECT classroom_id FROM classroom_teachers WHERE user_id = ?)', [$user['id']]],
            'parent' => ['c.parent_id = ?', [$user['id']]],
        };
    }

    public function all(array $user): array
    {
        [$where, $params] = self::visibleTo($user);

        return $this->db->all(
            "SELECT c.id, c.name, c.dob, c.allergies, r.name AS classroom, p.name AS parent,
                    a.checked_in_at, a.checked_out_at
             FROM children c
             JOIN classrooms r ON r.id = c.classroom_id
             JOIN users p ON p.id = c.parent_id
             LEFT JOIN attendance a ON a.child_id = c.id AND a.day = ?
             WHERE c.withdrawn_on IS NULL AND $where
             ORDER BY r.min_age_months, c.name",
            [$this->clock->today(), ...$params],
        );
    }

    /** Answers 404, not 403, for someone else's child, so ids cannot be probed. */
    public function find(int $id, array $user): array
    {
        [$where, $params] = self::visibleTo($user);

        return $this->db->one(
            "SELECT c.*, r.name AS classroom, p.name AS parent, p.phone AS parent_phone
             FROM children c
             JOIN classrooms r ON r.id = c.classroom_id
             JOIN users p ON p.id = c.parent_id
             WHERE c.id = ? AND $where",
            [$id, ...$params],
        ) ?? throw new HttpError(404, 'Child not found.');
    }

    public function profile(int $id, array $user): array
    {
        $child = $this->find($id, $user);
        if ($user['role'] === 'teacher') {
            unset($child['monthly_fee_paise']);
        }

        return $child + [
            'pickups' => $this->db->all(
                'SELECT id, name, relation, phone FROM authorised_pickups WHERE child_id = ? AND revoked_at IS NULL ORDER BY id',
                [$id],
            ),
            'attendance' => $this->db->all(
                'SELECT a.day, a.checked_in_at, a.checked_out_at, a.late_fee_paise, p.name AS collected_by
                 FROM attendance a LEFT JOIN authorised_pickups p ON p.id = a.pickup_id
                 WHERE a.child_id = ? ORDER BY a.day DESC LIMIT 10',
                [$id],
            ),
            'updates' => $this->db->all(
                'SELECT d.id, d.kind, d.body, d.created_at, u.name AS author
                 FROM daily_updates d JOIN users u ON u.id = d.author_id
                 WHERE d.child_id = ? ORDER BY d.created_at DESC, d.id DESC LIMIT 20',
                [$id],
            ),
        ];
    }

    public function addUpdate(int $childId, string $kind, string $body, array $user): int
    {
        $this->find($childId, $user);

        return $this->db->insert('daily_updates', [
            'child_id' => $childId,
            'author_id' => $user['id'],
            'kind' => $kind,
            'body' => $body,
            'created_at' => $this->clock->timestamp(),
        ]);
    }

    public function addPickup(int $childId, array $person, array $user): int
    {
        $this->find($childId, $user);

        return $this->db->transaction(function () use ($childId, $person, $user) {
            $id = $this->db->insert('authorised_pickups', ['child_id' => $childId] + $person);
            $this->audit->record($user['id'], 'pickup.authorised', $id);

            return $id;
        });
    }

    public function revokePickup(int $childId, int $pickupId, array $user): void
    {
        $this->find($childId, $user);
        $this->db->transaction(function () use ($childId, $pickupId, $user) {
            // Locks the list, so two people cannot each remove one of the last two entries.
            $active = array_column($this->db->all(
                'SELECT id FROM authorised_pickups WHERE child_id = ? AND revoked_at IS NULL FOR UPDATE',
                [$childId],
            ), 'id');
            if (!in_array($pickupId, $active, true)) {
                throw new HttpError(404, 'That person is not on the pickup list.');
            }
            if (count($active) === 1) {
                throw new HttpError(409, 'Add someone else before removing the last person who can collect this child.');
            }
            $this->db->run('UPDATE authorised_pickups SET revoked_at = ? WHERE id = ?', [$this->clock->timestamp(), $pickupId]);
            $this->audit->record($user['id'], 'pickup.revoked', $pickupId);
        });
    }

    /** Frees the seat; attendance and invoices stay on record. */
    public function withdraw(int $childId, array $user): void
    {
        $this->db->transaction(function () use ($childId, $user) {
            $changed = $this->db->run(
                'UPDATE children SET withdrawn_on = ? WHERE id = ? AND withdrawn_on IS NULL',
                [$this->clock->today(), $childId],
            );
            if ($changed === 0) {
                throw new HttpError(404, 'No enrolled child with that id.');
            }
            $this->audit->record($user['id'], 'child.withdrawn', $childId);
        });
    }
}
