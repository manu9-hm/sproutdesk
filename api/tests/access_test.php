<?php
declare(strict_types=1);

test('login: wrong password is refused, and five failures lock the account', function (Harness $t) {
    $attempt = ['email' => 'parent@example.test', 'password' => 'wrong'];
    for ($i = 0; $i < 5; $i++) {
        $t->call(401, null, 'POST', '/auth/login', $attempt);
    }
    $right = ['password' => 'correct horse'] + $attempt;
    $t->call(429, null, 'POST', '/auth/login', $right);
    $t->clock->set('2026-03-10 10:16:00');
    $t->call(200, null, 'POST', '/auth/login', $right);
});

test('login: the raw token is never stored, and logging out ends the session', function (Harness $t) {
    $t->same(0, $t->db->value('SELECT COUNT(*) FROM sessions WHERE token_hash = ?', [$t->tokens['admin']]));
    $t->call(200, 'admin', 'GET', '/me');
    $t->call(200, 'admin', 'POST', '/auth/logout');
    $t->call(401, 'admin', 'GET', '/me');
});

test('login: sessions expire after 12 hours', function (Harness $t) {
    $t->clock->set('2026-03-10 22:00:01');
    $t->call(401, 'admin', 'GET', '/me');
});

test('password: changing it signs out other devices but not this one', function (Harness $t) {
    $other = $t->app->auth->login('parent@example.test', 'correct horse')['token'];
    $t->call(422, 'parent', 'POST', '/me/password', ['current_password' => 'nope', 'new_password' => 'a much longer one']);
    $t->call(200, 'parent', 'POST', '/me/password', ['current_password' => 'correct horse', 'new_password' => 'a much longer one']);
    $t->call(200, 'parent', 'GET', '/me');
    $t->tokens['parent'] = $other;
    $t->call(401, 'parent', 'GET', '/me');
});

test('roles: parents see only their own children, and cannot probe for others', function (Harness $t) {
    $mine = $t->addChild('parent');
    $theirs = $t->addChild('other_parent');
    $t->same([$mine], array_column($t->call(200, 'parent', 'GET', '/children'), 'id'));
    $t->call(404, 'parent', 'GET', "/children/$theirs");
    $t->call(404, 'parent', 'POST', "/children/$theirs/pickups", ['name' => 'X', 'relation' => 'Y', 'phone' => '9876543210']);
});

test('roles: teachers are limited to their classrooms and never see fees', function (Harness $t) {
    $mine = $t->addChild();
    $theirs = $t->addChild('parent', ['classroom_id' => $t->addRoom('Nursery', 5)]);
    $t->same(false, array_key_exists('monthly_fee_paise', $t->call(200, 'teacher', 'GET', "/children/$mine")));
    $t->call(404, 'teacher', 'POST', "/children/$theirs/check-in");
    $t->call(403, 'teacher', 'GET', '/invoices');
});

test('roles: admin pages are closed to everyone else', function (Harness $t) {
    foreach (['/dashboard', '/enquiries'] as $path) {
        $t->call(401, null, 'GET', $path);
        $t->call(403, 'teacher', 'GET', $path);
        $t->call(403, 'parent', 'GET', $path);
        $t->call(200, 'admin', 'GET', $path);
    }
});

test('router: unknown paths are 404 and wrong methods are 405', function (Harness $t) {
    $t->call(404, null, 'GET', '/nope');
    $t->call(405, null, 'DELETE', '/auth/login');
});
