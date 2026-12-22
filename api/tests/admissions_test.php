<?php
declare(strict_types=1);

use SproutDesk\App;
use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\Request;

test('enquiry: every problem is reported at once, by field', function (Harness $t) {
    $fields = $t->call(422, null, 'POST', '/enquiries', [
        'child_name' => ' ', 'dob' => '2026-02-31', 'parent_name' => 'A', 'email' => 'nope', 'phone' => '12345',
    ])['fields'];
    $t->same(['child_name', 'dob', 'email', 'phone'], array_keys($fields));
});

test('enquiry: a filled honeypot is accepted but not saved', function (Harness $t) {
    $t->call(201, null, 'POST', '/enquiries', ['website' => 'http://spam.test']);
    $t->same(0, $t->db->value('SELECT COUNT(*) FROM enquiries'));
});

test('board: only allowed moves are accepted', function (Harness $t) {
    $id = $t->addEnquiry();
    $t->call(200, 'admin', 'PATCH', "/enquiries/$id", ['status' => 'closed']);
    $t->call(409, 'admin', 'PATCH', "/enquiries/$id", ['status' => 'waitlisted']);
    $t->call(422, 'admin', 'PATCH', "/enquiries/$id", ['status' => 'enrolled']);
});

test('enrol: creates the child, the parent login and the first pickup person', function (Harness $t) {
    $id = $t->addEnquiry();
    $result = $t->call(201, 'admin', 'POST', "/enquiries/$id/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
    $t->app->auth->login($result['parent_email'], $result['temporary_password']);
    $t->same('New Parent', $t->call(200, 'admin', 'GET', "/children/{$result['child_id']}")['pickups'][0]['name']);
    $t->call(409, 'admin', 'POST', "/enquiries/$id/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
});

test('enrol: a sibling joins the existing parent account', function (Harness $t) {
    $id = $t->addEnquiry('parent@example.test');
    $result = $t->call(201, 'admin', 'POST', "/enquiries/$id/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
    $t->same(null, $result['temporary_password']);
    $t->same(1, count($t->call(200, 'parent', 'GET', '/children')));
});

test('enrol: a full room and a wrong age are refused, and nothing is half-saved', function (Harness $t) {
    $tooOld = $t->addEnquiry('old@example.test', ['dob' => '2020-01-01']);
    $t->call(422, 'admin', 'POST', "/enquiries/$tooOld/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
    $t->addChild();
    $child = $t->addChild();
    $id = $t->addEnquiry();
    $t->call(409, 'admin', 'POST', "/enquiries/$id/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
    $t->same(0, $t->db->value("SELECT COUNT(*) FROM users WHERE email IN ('new@example.test', 'old@example.test')"));

    $t->call(200, 'admin', 'POST', "/children/$child/withdraw");
    $t->call(201, 'admin', 'POST', "/enquiries/$id/enrol", ['classroom_id' => $t->room, 'monthly_fee_paise' => 900000]);
});

test('enrol: six simultaneous requests for the last seat enrol exactly one child', function (Harness $t) {
    $t->addChild(); // two seats, so one is left
    $enquiries = array_map(fn (int $i) => $t->addEnquiry("race$i@example.test"), range(1, 6));
    $startAt = microtime(true) + 0.5;

    $workers = [];
    foreach ($enquiries as $id) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            // Separate process, separate connection, all released at the same instant.
            $clock = new Clock();
            $clock->set('2026-03-10 10:00:00');
            $app = new App(Database::connect(Harness::databaseName()), $clock);
            time_sleep_until($startAt);
            $response = $app->handle(new Request('POST', "/enquiries/$id/enrol", [], [
                'classroom_id' => $t->room, 'monthly_fee_paise' => 900000,
            ], $t->tokens['admin']));
            // SIGKILL skips destructors, which would close the parent process's shared connection.
            file_put_contents(sys_get_temp_dir() . "/sproutdesk-race-$id", (string) $response->status);
            posix_kill(getmypid(), SIGKILL);
        }
        $workers[] = $pid;
    }
    foreach ($workers as $pid) {
        pcntl_waitpid($pid, $status);
    }

    $statuses = array_map(function (int $id) {
        $file = sys_get_temp_dir() . "/sproutdesk-race-$id";
        $status = (int) file_get_contents($file);
        unlink($file);

        return $status;
    }, $enquiries);
    sort($statuses);
    $t->same([201, 409, 409, 409, 409, 409], $statuses, 'statuses');
    $t->same(2, $t->db->value('SELECT COUNT(*) FROM children WHERE classroom_id = ?', [$t->room]), 'children in room');
});
