<?php
declare(strict_types=1);

use SproutDesk\App;
use SproutDesk\Http\Input;
use SproutDesk\Http\Request;
use SproutDesk\Http\Response;
use SproutDesk\Http\Router;

// Every endpoint in one place: who may call it, what it accepts, which service does the work.
return function (Router $router, App $app): void {
    $admin = ['admin'];
    $staff = ['admin', 'teacher'];
    $family = ['admin', 'parent'];
    $everyone = ['admin', 'teacher', 'parent'];

    $router->add('GET', '/health', null, fn () => new Response(['ok' => $app->db->value('SELECT 1') === 1]));

    // Sign-in
    $router->add('POST', '/auth/login', null, function (Request $r) use ($app) {
        $in = new Input($r->body);
        [$email, $password] = [$in->email('email'), $in->text('password', 200)];
        $in->check();

        return new Response($app->auth->login($email, $password));
    });
    $router->add('POST', '/auth/logout', $everyone, function (Request $r) use ($app) {
        $app->auth->logout($r->token);

        return new Response(['ok' => true]);
    });
    $router->add('GET', '/me', $everyone, fn (Request $r) => new Response($r->user));
    $router->add('POST', '/me/password', $everyone, function (Request $r) use ($app) {
        $in = new Input($r->body);
        [$current, $new] = [$in->text('current_password', 200), $in->text('new_password', 72)];
        if ($new !== null && mb_strlen($new) < 10) {
            $in->fail('new_password', 'Use at least 10 characters.');
        }
        $in->check();
        $app->auth->changePassword($r->user['id'], $current, $new, $r->token);

        return new Response(['ok' => true]);
    });

    // Admissions
    $router->add('POST', '/enquiries', null, function (Request $r) use ($app) {
        // Hidden form field: people leave it empty, form-filling bots do not.
        if (($r->body['website'] ?? '') !== '') {
            return new Response(['ok' => true], 201);
        }
        $in = new Input($r->body);
        $enquiry = [
            'child_name' => $in->text('child_name', 120),
            'dob' => $in->date('dob'),
            'parent_name' => $in->text('parent_name', 120),
            'email' => $in->email('email'),
            'phone' => $in->phone('phone'),
            'message' => $in->text('message', 1000, required: false),
        ];
        if ($enquiry['dob'] !== null && $enquiry['dob'] > $app->clock->today()) {
            $in->fail('dob', 'The date of birth cannot be in the future.');
        }
        $in->check();
        $app->admissions->submit($enquiry);

        return new Response(['ok' => true], 201);
    });
    $router->add('GET', '/enquiries', $admin, fn () => new Response($app->admissions->all()));
    $router->add('PATCH', '/enquiries/{id}', $admin, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        $status = $in->choice('status', ['new', 'visit_booked', 'waitlisted', 'closed']);
        $visitOn = $status === 'visit_booked' ? $in->date('visit_on') : null;
        if ($visitOn !== null && $visitOn < $app->clock->today()) {
            $in->fail('visit_on', 'Choose today or a later date.');
        }
        $in->check();
        $app->admissions->move($id, $status, $visitOn);

        return new Response(['ok' => true]);
    });
    $router->add('POST', '/enquiries/{id}/enrol', $admin, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        [$room, $fee] = [$in->int('classroom_id', 1, 999_999_999), $in->int('monthly_fee_paise', 1_00, 10_00_000_00)];
        $in->check();

        return new Response($app->admissions->enrol($id, $room, $fee, $r->user['id']), 201);
    });

    // Children
    $router->add('GET', '/children', $everyone, fn (Request $r) => new Response($app->children->all($r->user)));
    $router->add('GET', '/children/{id}', $everyone, fn (Request $r, int $id) => new Response($app->children->profile($id, $r->user)));
    $router->add('POST', '/children/{id}/updates', $staff, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        [$kind, $body] = [$in->choice('kind', ['meal', 'nap', 'activity', 'note']), $in->text('body', 500)];
        $in->check();

        return new Response(['id' => $app->children->addUpdate($id, $kind, $body, $r->user)], 201);
    });
    $router->add('POST', '/children/{id}/pickups', $family, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        $person = ['name' => $in->text('name', 120), 'relation' => $in->text('relation', 60), 'phone' => $in->phone('phone')];
        $in->check();

        return new Response(['id' => $app->children->addPickup($id, $person, $r->user)], 201);
    });
    $router->add('DELETE', '/children/{id}/pickups/{pickup}', $family, function (Request $r, int $id, int $pickup) use ($app) {
        $app->children->revokePickup($id, $pickup, $r->user);

        return new Response(['ok' => true]);
    });
    $router->add('POST', '/children/{id}/withdraw', $admin, function (Request $r, int $id) use ($app) {
        $app->children->withdraw($id, $r->user);

        return new Response(['ok' => true]);
    });

    // Attendance
    $router->add('GET', '/register', $staff, function (Request $r) use ($app) {
        $in = new Input($r->query + ['date' => $app->clock->today()]);
        $day = $in->date('date');
        $in->check();

        return new Response(['day' => $day, 'today' => $app->clock->today(), 'children' => $app->attendance->register($day, $r->user)]);
    });
    $router->add('POST', '/children/{id}/check-in', $staff, function (Request $r, int $id) use ($app) {
        $app->attendance->checkIn($id, $r->user);

        return new Response(['ok' => true], 201);
    });
    $router->add('POST', '/children/{id}/check-out', $staff, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        $pickup = $in->int('pickup_id', 1, 999_999_999);
        $in->check();

        return new Response(['late_fee_paise' => $app->attendance->checkOut($id, $pickup, $r->user)]);
    });

    // Billing
    $router->add('GET', '/invoices', $family, fn (Request $r) => new Response($app->billing->invoices($r->user)));
    $router->add('POST', '/invoices/generate', $admin, function (Request $r) use ($app) {
        $in = new Input($r->body);
        $period = $in->month('period');
        $in->check();

        return new Response($app->billing->generate($period, $r->user['id']), 201);
    });
    $router->add('POST', '/invoices/{id}/payments', $admin, function (Request $r, int $id) use ($app) {
        $in = new Input($r->body);
        $amount = $in->int('amount_paise', 1, 10_00_000_00);
        $method = $in->choice('method', ['upi', 'cash', 'card', 'bank_transfer']);
        $key = $in->text('idempotency_key', 64);
        $in->check();

        return new Response($app->billing->pay($id, $amount, $method, $key, $r->user['id']), 201);
    });

    // Overview
    $router->add('GET', '/classrooms', $staff, fn () => new Response($app->overview->classrooms()));
    $router->add('GET', '/dashboard', $admin, fn () => new Response($app->overview->dashboard()));
};
