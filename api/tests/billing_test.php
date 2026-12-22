<?php
declare(strict_types=1);

use SproutDesk\Services\Billing;

test('invoices: running a month twice does not bill twice', function (Harness $t) {
    $t->addChild();
    $t->same(1, $t->call(201, 'admin', 'POST', '/invoices/generate', ['period' => '2026-03'])['created']);
    $t->same(0, $t->call(201, 'admin', 'POST', '/invoices/generate', ['period' => '2026-03'])['created']);
    $t->call(422, 'admin', 'POST', '/invoices/generate', ['period' => '2026-04']);
});

test('invoices: last month\'s late fees are added, this month\'s are not', function (Harness $t) {
    $child = $t->addChild();
    foreach (['2026-02-27' => 20000, '2026-03-02' => 10000] as $day => $fee) {
        $t->db->insert('attendance', [
            'child_id' => $child, 'day' => $day, 'checked_in_at' => "$day 09:00:00",
            'checked_in_by' => $t->users['teacher'], 'late_fee_paise' => $fee,
        ]);
    }
    $t->call(201, 'admin', 'POST', '/invoices/generate', ['period' => '2026-03']);
    $invoice = $t->call(200, 'parent', 'GET', '/invoices')[0];
    $t->same(1020000, $invoice['total_paise']);
    $t->same(['Monthly fee', 'Late pickup, February'], array_column($invoice['lines'], 'description'));
});

test('invoices: joining mid-month is charged by days left', function (Harness $t) {
    $march = new DateTimeImmutable('2026-03-01');
    $t->same(1000000, Billing::proratedFee(1000000, '2026-01-15', $march));
    $t->same(1000000, Billing::proratedFee(1000000, '2026-03-01', $march));
    $t->same(516100, Billing::proratedFee(1000000, '2026-03-16', $march)); // 16 of 31 days
});

test('payments: a retry counts once, and overpaying is refused', function (Harness $t) {
    $t->addChild();
    $t->call(201, 'admin', 'POST', '/invoices/generate', ['period' => '2026-03']);
    $id = $t->call(200, 'admin', 'GET', '/invoices')[0]['id'];
    $payment = ['amount_paise' => 600000, 'method' => 'upi', 'idempotency_key' => 'form-1'];
    $first = $t->call(201, 'admin', 'POST', "/invoices/$id/payments", $payment);
    $again = $t->call(201, 'admin', 'POST', "/invoices/$id/payments", $payment);
    $t->same($first['payment_id'], $again['payment_id']);
    $t->same('part_paid', $t->call(200, 'admin', 'GET', '/invoices')[0]['status']);

    $t->call(409, 'admin', 'POST', "/invoices/$id/payments", ['amount_paise' => 1] + $payment);
    $t->call(422, 'admin', 'POST', "/invoices/$id/payments", ['idempotency_key' => 'form-2'] + $payment);
    $t->call(201, 'admin', 'POST', "/invoices/$id/payments", ['idempotency_key' => 'form-3', 'amount_paise' => 400000] + $payment);
    $t->same('paid', $t->call(200, 'admin', 'GET', '/invoices')[0]['status']);
});

test('invoices: parents see only their own', function (Harness $t) {
    $t->addChild('other_parent');
    $t->call(201, 'admin', 'POST', '/invoices/generate', ['period' => '2026-03']);
    $t->same([], $t->call(200, 'parent', 'GET', '/invoices'));
});
