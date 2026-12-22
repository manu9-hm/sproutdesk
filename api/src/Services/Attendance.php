<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use DateTimeImmutable;
use PDOException;
use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;

final class Attendance
{
    private const CLOSES_AT = '18:30';
    private const GRACE_MINUTES = 10;
    private const LATE_BLOCK_MINUTES = 15;
    private const LATE_BLOCK_PAISE = 100_00;

    public function __construct(
        private readonly Database $db,
        private readonly Clock $clock,
        private readonly Audit $audit,
        private readonly Children $children,
    ) {}

    public function register(string $day, array $user): array
    {
        [$where, $params] = Children::visibleTo($user);
        $rows = $this->db->all(
            "SELECT c.id, c.name, c.allergies, r.id AS classroom_id, r.name AS classroom,
                    a.checked_in_at, a.checked_out_at, a.late_fee_paise, p.name AS collected_by
             FROM children c
             JOIN classrooms r ON r.id = c.classroom_id
             LEFT JOIN attendance a ON a.child_id = c.id AND a.day = ?
             LEFT JOIN authorised_pickups p ON p.id = a.pickup_id
             WHERE c.enrolled_on <= ? AND (c.withdrawn_on IS NULL OR c.withdrawn_on > ?) AND $where
             ORDER BY r.min_age_months, c.name",
            [$day, $day, $day, ...$params],
        );

        // One query for every pickup list, instead of one per child.
        $pickups = [];
        foreach ($this->db->all(
            "SELECT p.id, p.child_id, p.name, p.relation
             FROM authorised_pickups p JOIN children c ON c.id = p.child_id
             WHERE p.revoked_at IS NULL AND $where ORDER BY p.id",
            $params,
        ) as $person) {
            $pickups[$person['child_id']][] = $person;
        }

        return array_map(fn (array $row) => $row + ['pickups' => $pickups[$row['id']] ?? []], $rows);
    }

    public function checkIn(int $childId, array $user): void
    {
        $child = $this->children->find($childId, $user);
        if ($child['withdrawn_on'] !== null) {
            throw new HttpError(409, "{$child['name']} is no longer enrolled.");
        }
        try {
            $this->db->insert('attendance', [
                'child_id' => $childId,
                'day' => $this->clock->today(),
                'checked_in_at' => $this->clock->timestamp(),
                'checked_in_by' => $user['id'],
            ]);
        } catch (PDOException $error) {
            // The unique key decides, so a double tap cannot create two entries.
            throw ($error->errorInfo[1] ?? null) === 1062
                ? new HttpError(409, "{$child['name']} is already checked in today.")
                : $error;
        }
    }

    /** A child leaves only with someone on their current pickup list. */
    public function checkOut(int $childId, int $pickupId, array $user): int
    {
        $child = $this->children->find($childId, $user);

        return $this->db->transaction(function () use ($child, $childId, $pickupId, $user) {
            // FOR UPDATE: a parent revoking this person right now has to finish first, or wait.
            $person = $this->db->one(
                'SELECT id FROM authorised_pickups WHERE id = ? AND child_id = ? AND revoked_at IS NULL FOR UPDATE',
                [$pickupId, $childId],
            );
            if ($person === null) {
                throw new HttpError(403, "That person is not allowed to collect {$child['name']}.");
            }

            $lateFee = self::lateFee($this->clock->now());
            $changed = $this->db->run(
                'UPDATE attendance SET checked_out_at = ?, checked_out_by = ?, pickup_id = ?, late_fee_paise = ?
                 WHERE child_id = ? AND day = ? AND checked_out_at IS NULL',
                [$this->clock->timestamp(), $user['id'], $pickupId, $lateFee, $childId, $this->clock->today()],
            );
            if ($changed === 0) {
                throw new HttpError(409, "{$child['name']} is not checked in right now.");
            }
            $this->audit->record($user['id'], 'child.checked_out', $childId);

            return $lateFee;
        });
    }

    /** Rs 100 for each 15 minutes started after closing, once the 10-minute grace has passed. */
    public static function lateFee(DateTimeImmutable $leftAt): int
    {
        [$hour, $minute] = array_map('intval', explode(':', self::CLOSES_AT));
        $closing = $leftAt->setTime($hour, $minute);
        $minutesLate = intdiv($leftAt->getTimestamp() - $closing->getTimestamp(), 60);

        return $minutesLate <= self::GRACE_MINUTES
            ? 0
            : (int) ceil($minutesLate / self::LATE_BLOCK_MINUTES) * self::LATE_BLOCK_PAISE;
    }
}
