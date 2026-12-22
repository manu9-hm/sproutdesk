<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use SproutDesk\Clock;
use SproutDesk\Database;

final class Overview
{
    public function __construct(private readonly Database $db, private readonly Clock $clock) {}

    public function classrooms(): array
    {
        $rooms = $this->db->all(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM children c WHERE c.classroom_id = r.id AND c.withdrawn_on IS NULL) AS enrolled,
                    (SELECT COUNT(*) FROM classroom_teachers t WHERE t.classroom_id = r.id) AS teachers,
                    (SELECT COUNT(*) FROM attendance a JOIN children c ON c.id = a.child_id
                      WHERE c.classroom_id = r.id AND a.day = ? AND a.checked_out_at IS NULL) AS present
             FROM classrooms r ORDER BY r.min_age_months',
            [$this->clock->today()],
        );

        return array_map(fn (array $room) => $room + [
            'teachers_needed' => (int) ceil($room['present'] / $room['children_per_teacher']),
        ], $rooms);
    }

    public function dashboard(): array
    {
        $today = $this->clock->today();
        $month = $this->clock->now()->format('Y-m-01');

        return [
            'classrooms' => $this->classrooms(),
            'new_enquiries' => $this->db->value("SELECT COUNT(*) FROM enquiries WHERE status = 'new'"),
            'visits' => $this->db->all(
                "SELECT id, child_name, parent_name, phone, visit_on FROM enquiries
                 WHERE status = 'visit_booked' AND visit_on >= ? ORDER BY visit_on LIMIT 5",
                [$today],
            ),
            'owed_paise' => (int) $this->db->value('SELECT COALESCE(SUM(total_paise - paid_paise), 0) FROM invoices'),
            'overdue_paise' => (int) $this->db->value(
                'SELECT COALESCE(SUM(total_paise - paid_paise), 0) FROM invoices WHERE due_on < ?',
                [$today],
            ),
            'collected_paise' => (int) $this->db->value(
                'SELECT COALESCE(SUM(amount_paise), 0) FROM payments WHERE paid_at >= ?',
                [$month],
            ),
        ];
    }
}
