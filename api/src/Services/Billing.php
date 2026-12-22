<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use DateTimeImmutable;
use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;

final class Billing
{
    private const DAYS_TO_PAY = 7;

    public function __construct(
        private readonly Database $db,
        private readonly Clock $clock,
        private readonly Audit $audit,
    ) {}

    public function invoices(array $user): array
    {
        [$where, $params] = Children::visibleTo($user);
        $invoices = $this->db->all(
            "SELECT i.*, c.name AS child, p.name AS parent,
                    CASE WHEN i.paid_paise >= i.total_paise THEN 'paid'
                         WHEN i.due_on < ? THEN 'overdue'
                         WHEN i.paid_paise > 0 THEN 'part_paid'
                         ELSE 'unpaid' END AS status
             FROM invoices i
             JOIN children c ON c.id = i.child_id
             JOIN users p ON p.id = c.parent_id
             WHERE $where
             ORDER BY i.period DESC, c.name",
            [$this->clock->today(), ...$params],
        );

        $lines = [];
        foreach ($this->db->all(
            "SELECT l.invoice_id, l.description, l.amount_paise
             FROM invoice_lines l
             JOIN invoices i ON i.id = l.invoice_id
             JOIN children c ON c.id = i.child_id
             WHERE $where ORDER BY l.id",
            $params,
        ) as $line) {
            $lines[$line['invoice_id']][] = $line;
        }

        return array_map(fn (array $row) => $row + ['lines' => $lines[$row['id']] ?? []], $invoices);
    }

    /**
     * Creates one invoice per enrolled child for a month: that month's fee, plus late
     * pickup fees from the month before. Safe to run again: children already invoiced
     * are skipped, and the unique key on (child_id, period) backs that up.
     */
    public function generate(string $period, int $adminId): array
    {
        // A future month would be billed before the previous month's late fees are known.
        if ($period > $this->clock->now()->format('Y-m')) {
            throw new HttpError(422, 'Invoices can only be created up to the current month.', ['period' => 'Choose this month or an earlier one.']);
        }
        $first = new DateTimeImmutable("$period-01");
        $last = $first->modify('last day of this month');

        return $this->db->transaction(function () use ($period, $first, $last, $adminId) {
            $children = $this->db->all(
                'SELECT c.id, c.monthly_fee_paise, c.enrolled_on, COALESCE(SUM(a.late_fee_paise), 0) AS late_paise
                 FROM children c
                 LEFT JOIN attendance a ON a.child_id = c.id AND a.day >= ? AND a.day < ?
                 WHERE c.enrolled_on <= ?
                   AND (c.withdrawn_on IS NULL OR c.withdrawn_on >= ?)
                   AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.child_id = c.id AND i.period = ?)
                 GROUP BY c.id, c.monthly_fee_paise, c.enrolled_on',
                [
                    $first->modify('-1 month')->format('Y-m-d'), $first->format('Y-m-d'),
                    $last->format('Y-m-d'), $first->format('Y-m-d'), $period,
                ],
            );

            foreach ($children as $child) {
                $fee = self::proratedFee($child['monthly_fee_paise'], $child['enrolled_on'], $first);
                $lines = [[$fee === $child['monthly_fee_paise'] ? 'Monthly fee' : 'Monthly fee, from joining date', $fee]];
                if ($child['late_paise'] > 0) {
                    $lines[] = ['Late pickup, ' . $first->modify('-1 month')->format('F'), (int) $child['late_paise']];
                }

                $invoiceId = $this->db->insert('invoices', [
                    'child_id' => $child['id'],
                    'period' => $period,
                    'total_paise' => array_sum(array_column($lines, 1)),
                    'due_on' => $this->clock->now()->modify('+' . self::DAYS_TO_PAY . ' days')->format('Y-m-d'),
                    'created_at' => $this->clock->timestamp(),
                ]);
                foreach ($lines as [$description, $amount]) {
                    $this->db->insert('invoice_lines', [
                        'invoice_id' => $invoiceId, 'description' => $description, 'amount_paise' => $amount,
                    ]);
                }
                $this->audit->record($adminId, 'invoice.created', $invoiceId);
            }

            return ['created' => count($children)];
        });
    }

    /**
     * Records a payment. The browser sends one idempotency key per payment form, so a
     * retry after a dropped connection returns the first result instead of paying twice.
     */
    public function pay(int $invoiceId, int $amountPaise, string $method, string $key, int $adminId): array
    {
        return $this->db->transaction(function () use ($invoiceId, $amountPaise, $method, $key, $adminId) {
            $invoice = $this->db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId])
                ?? throw new HttpError(404, 'Invoice not found.');

            $earlier = $this->db->one('SELECT * FROM payments WHERE idempotency_key = ?', [$key]);
            if ($earlier) {
                return $earlier['invoice_id'] === $invoiceId && $earlier['amount_paise'] === $amountPaise
                    ? ['payment_id' => $earlier['id'], 'repeated' => true]
                    : throw new HttpError(409, 'That payment key was already used for a different payment.');
            }

            $owed = $invoice['total_paise'] - $invoice['paid_paise'];
            if ($amountPaise > $owed) {
                throw new HttpError(422, 'That is more than the amount owed.', [
                    'amount_paise' => 'Only Rs ' . number_format($owed / 100, 2) . ' is owed.',
                ]);
            }

            $paymentId = $this->db->insert('payments', [
                'invoice_id' => $invoiceId,
                'amount_paise' => $amountPaise,
                'method' => $method,
                'idempotency_key' => $key,
                'received_by' => $adminId,
                'paid_at' => $this->clock->timestamp(),
            ]);
            $this->db->run('UPDATE invoices SET paid_paise = paid_paise + ? WHERE id = ?', [$amountPaise, $invoiceId]);
            $this->audit->record($adminId, 'payment.recorded', $paymentId);

            return ['payment_id' => $paymentId, 'repeated' => false];
        });
    }

    /** Joining mid-month is charged by days left, rounded to a whole rupee. */
    public static function proratedFee(int $feePaise, string $enrolledOn, DateTimeImmutable $firstOfMonth): int
    {
        $joined = new DateTimeImmutable($enrolledOn);
        if ($joined <= $firstOfMonth) {
            return $feePaise;
        }
        $days = (int) $firstOfMonth->format('t');
        $daysLeft = $days - (int) $joined->format('j') + 1;

        return (int) round($feePaise * $daysLeft / $days / 100) * 100;
    }
}
