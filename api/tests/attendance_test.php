<?php
declare(strict_types=1);

use SproutDesk\Services\Attendance;

test('register: a child can be checked in once a day', function (Harness $t) {
    $child = $t->addChild();
    $t->call(201, 'teacher', 'POST', "/children/$child/check-in");
    $t->call(409, 'teacher', 'POST', "/children/$child/check-in");
    $t->clock->set('2026-03-10 21:00:00');
    $t->same(1, count($t->call(200, 'teacher', 'GET', '/register')['children']));
});

test('pickup: only someone on this child\'s current list can collect them', function (Harness $t) {
    $child = $t->addChild();
    $nani = $t->addPickup($child);
    $driver = $t->addPickup($child, 'Driver');
    $stranger = $t->addPickup($t->addChild('other_parent'), 'Someone else');
    $t->call(409, 'teacher', 'POST', "/children/$child/check-out", ['pickup_id' => $nani]); // not checked in yet
    $t->call(201, 'teacher', 'POST', "/children/$child/check-in");
    $t->call(403, 'teacher', 'POST', "/children/$child/check-out", ['pickup_id' => $stranger]);
    $t->call(200, 'parent', 'DELETE', "/children/$child/pickups/$driver");
    $t->call(403, 'teacher', 'POST', "/children/$child/check-out", ['pickup_id' => $driver]);
    $t->call(200, 'teacher', 'POST', "/children/$child/check-out", ['pickup_id' => $nani]);
    $t->call(409, 'teacher', 'POST', "/children/$child/check-out", ['pickup_id' => $nani]); // already gone
});

test('pickup: the last person on the list cannot be removed', function (Harness $t) {
    $child = $t->addChild();
    $nani = $t->addPickup($child);
    $t->call(409, 'parent', 'DELETE', "/children/$child/pickups/$nani");
});

test('late fee: grace period, then Rs 100 per 15 minutes started', function (Harness $t) {
    foreach (['17:00' => 0, '18:30' => 0, '18:40' => 0, '18:41' => 10000, '18:45' => 10000, '18:46' => 20000, '19:31' => 50000] as $time => $fee) {
        $t->same($fee, Attendance::lateFee(new DateTimeImmutable("2026-03-10 $time")), "fee at $time");
    }
});
