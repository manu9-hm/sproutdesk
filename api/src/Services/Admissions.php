<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use DateTimeImmutable;
use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;

final class Admissions
{
    /** Allowed moves on the board. "enrolled" is reached only through enrol(). */
    private const MOVES = [
        'new' => ['visit_booked', 'waitlisted', 'closed'],
        'visit_booked' => ['visit_booked', 'waitlisted', 'closed'],
        'waitlisted' => ['visit_booked', 'closed'],
        'closed' => ['new'],
        'enrolled' => [],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly Clock $clock,
        private readonly Audit $audit,
    ) {}

    public function submit(array $enquiry): int
    {
        return $this->db->insert('enquiries', $enquiry + ['created_at' => $this->clock->timestamp()]);
    }

    /** Oldest first, so the waitlist reads in the order families joined it. */
    public function all(): array
    {
        return $this->db->all(
            'SELECT e.*, TIMESTAMPDIFF(MONTH, e.dob, ?) AS age_months, c.id AS suggested_classroom_id
             FROM enquiries e
             LEFT JOIN classrooms c
               ON TIMESTAMPDIFF(MONTH, e.dob, ?) >= c.min_age_months
              AND TIMESTAMPDIFF(MONTH, e.dob, ?) < c.max_age_months
             ORDER BY e.created_at, e.id',
            array_fill(0, 3, $this->clock->today()),
        );
    }

    public function move(int $id, string $status, ?string $visitOn): void
    {
        $this->db->transaction(function () use ($id, $status, $visitOn) {
            $enquiry = $this->lockEnquiry($id);
            if (!in_array($status, self::MOVES[$enquiry['status']], true)) {
                throw new HttpError(409, "An enquiry cannot go from {$enquiry['status']} to $status.");
            }
            $this->db->run(
                'UPDATE enquiries SET status = ?, visit_on = ? WHERE id = ?',
                [$status, $status === 'visit_booked' ? $visitOn : $enquiry['visit_on'], $id],
            );
        });
    }

    /**
     * Turns an enquiry into an enrolled child, creating the parent's login if needed.
     *
     * Two admins can press "Enrol" for the last seat at the same moment. FOR UPDATE on
     * the classroom row makes the second one wait, and it then counts the first one's
     * child. The count must stay AFTER the lock: under REPEATABLE READ the first plain
     * SELECT fixes what this transaction can see.
     */
    public function enrol(int $enquiryId, int $classroomId, int $feePaise, int $adminId): array
    {
        return $this->db->transaction(function () use ($enquiryId, $classroomId, $feePaise, $adminId) {
            $enquiry = $this->lockEnquiry($enquiryId);
            if (in_array($enquiry['status'], ['enrolled', 'closed'], true)) {
                throw new HttpError(409, "This enquiry is already {$enquiry['status']}.");
            }

            $room = $this->db->one('SELECT * FROM classrooms WHERE id = ? FOR UPDATE', [$classroomId])
                ?? throw new HttpError(404, 'Classroom not found.');

            $enrolled = $this->db->value(
                'SELECT COUNT(*) FROM children WHERE classroom_id = ? AND withdrawn_on IS NULL',
                [$classroomId],
            );
            if ($enrolled >= $room['capacity']) {
                throw new HttpError(409, "{$room['name']} is full. Move this family to the waitlist instead.");
            }

            $age = self::ageInMonths($enquiry['dob'], $this->clock->now());
            if ($age < $room['min_age_months'] || $age >= $room['max_age_months']) {
                throw new HttpError(422, "{$enquiry['child_name']} is $age months old, outside the age range for {$room['name']}.");
            }

            [$parentId, $temporaryPassword] = $this->findOrCreateParent($enquiry);
            $childId = $this->db->insert('children', [
                'name' => $enquiry['child_name'],
                'dob' => $enquiry['dob'],
                'parent_id' => $parentId,
                'classroom_id' => $classroomId,
                'monthly_fee_paise' => $feePaise,
                'enrolled_on' => $this->clock->today(),
            ]);
            $this->db->insert('authorised_pickups', [
                'child_id' => $childId,
                'name' => $enquiry['parent_name'],
                'relation' => 'Parent',
                'phone' => $enquiry['phone'],
            ]);
            $this->db->run("UPDATE enquiries SET status = 'enrolled', child_id = ? WHERE id = ?", [$childId, $enquiryId]);
            $this->audit->record($adminId, 'child.enrolled', $childId);

            return ['child_id' => $childId, 'parent_email' => $enquiry['email'], 'temporary_password' => $temporaryPassword];
        });
    }

    public static function ageInMonths(string $dob, DateTimeImmutable $on): int
    {
        $age = (new DateTimeImmutable($dob))->diff($on);

        return $age->invert ? 0 : $age->y * 12 + $age->m;
    }

    private function lockEnquiry(int $id): array
    {
        return $this->db->one('SELECT * FROM enquiries WHERE id = ? FOR UPDATE', [$id])
            ?? throw new HttpError(404, 'Enquiry not found.');
    }

    /** @return array{0: int, 1: ?string} parent id, and a password only for a new account */
    private function findOrCreateParent(array $enquiry): array
    {
        $existing = $this->db->one('SELECT id, role FROM users WHERE email = ?', [$enquiry['email']]);
        if ($existing) {
            return $existing['role'] === 'parent'
                ? [$existing['id'], null]
                : throw new HttpError(409, 'That email belongs to a staff account. Ask the family for another one.');
        }
        $password = bin2hex(random_bytes(5));

        return [$this->db->insert('users', [
            'name' => $enquiry['parent_name'],
            'email' => $enquiry['email'],
            'phone' => $enquiry['phone'],
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'parent',
            'created_at' => $this->clock->timestamp(),
        ]), $password];
    }
}
