<?php
declare(strict_types=1);

// Rebuilds the database from schema.sql and fills it with invented demo data.
// Usage: php bin/seed.php --yes     (it deletes everything first)

require __DIR__ . '/../src/autoload.php';

use SproutDesk\App;
use SproutDesk\Clock;
use SproutDesk\Database;

if (!in_array('--yes', $argv, true)) {
    exit("This deletes everything in the database. Run it again with --yes to continue.\n");
}

$db = Database::connect();
$db->loadSchema();
mt_srand(7); // same demo data every time

$clock = new Clock();
$app = new App($db, $clock);
$now = new DateTimeImmutable();
$hash = password_hash('sprout-demo', PASSWORD_DEFAULT);

$user = fn (string $name, string $email, string $role, string $phone) => $db->insert('users', [
    'name' => $name, 'email' => $email, 'role' => $role, 'phone' => $phone,
    'password_hash' => $hash, 'created_at' => $now->format('Y-m-d H:i:s'),
]);

$admin = $user('Kavita Rao', 'admin@sproutdesk.test', 'admin', '9800000001');
$teachers = [
    $user('Neha Bisht', 'teacher@sproutdesk.test', 'teacher', '9800000002'),
    $user('Farah Khan', 'farah@sproutdesk.test', 'teacher', '9800000003'),
    $user('Joel Dsouza', 'joel@sproutdesk.test', 'teacher', '9800000004'),
    $user('Ritu Saini', 'ritu@sproutdesk.test', 'teacher', '9800000005'),
];

// name, youngest, oldest (months), seats, children per teacher, monthly fee in rupees
$rooms = [];
foreach ([
    ['Daycare', 6, 18, 4, 3, 14500, [0]],
    ['Playgroup', 18, 30, 8, 5, 11000, [0, 1]],
    ['Nursery', 30, 42, 10, 8, 9500, [2]],
    ['Kindergarten', 42, 72, 12, 10, 9000, [3]],
] as [$name, $min, $max, $capacity, $ratio, $fee, $staff]) {
    $id = $db->insert('classrooms', [
        'name' => $name, 'min_age_months' => $min, 'max_age_months' => $max,
        'capacity' => $capacity, 'children_per_teacher' => $ratio,
    ]);
    foreach ($staff as $index) {
        $db->insert('classroom_teachers', ['classroom_id' => $id, 'user_id' => $teachers[$index]]);
    }
    $rooms[$name] = ['id' => $id, 'fee' => $fee];
}

// child, age in months, room, parent, allergies
$families = [
    ['Aarav Mehta', 11, 'Daycare', 'Pooja Mehta', null],
    ['Ira Sethi', 14, 'Daycare', 'Karan Sethi', 'Dairy'],
    ['Zoya Ali', 9, 'Daycare', 'Imran Ali', null],
    ['Vihaan Nair', 16, 'Daycare', 'Lakshmi Nair', null],
    ['Myra Kapoor', 22, 'Playgroup', 'Rohit Kapoor', null],
    ['Kabir Anand', 25, 'Playgroup', 'Simran Anand', 'Peanuts'],
    ['Tara Joshi', 20, 'Playgroup', 'Amit Joshi', null],
    ['Reyansh Gupta', 28, 'Playgroup', 'Nidhi Gupta', null],
    ['Anaya Pillai', 24, 'Playgroup', 'Suresh Pillai', null],
    ['Dev Malhotra', 27, 'Playgroup', 'Ankita Malhotra', null],
    ['Diya Mehta', 34, 'Nursery', 'Pooja Mehta', 'Egg'],
    ['Arjun Bose', 38, 'Nursery', 'Mitali Bose', null],
    ['Sara Thomas', 32, 'Nursery', 'Jacob Thomas', null],
    ['Yash Chauhan', 40, 'Nursery', 'Seema Chauhan', null],
    ['Navya Iyer', 36, 'Nursery', 'Ganesh Iyer', null],
    ['Rehan Qureshi', 50, 'Kindergarten', 'Sana Qureshi', 'Bee stings'],
    ['Pihu Agarwal', 46, 'Kindergarten', 'Vikas Agarwal', null],
    ['Ishaan Reddy', 58, 'Kindergarten', 'Deepa Reddy', null],
    ['Avni Srivastava', 62, 'Kindergarten', 'Manoj Srivastava', null],
    ['Om Deshmukh', 55, 'Kindergarten', 'Shruti Deshmukh', null],
];

$parents = [];
$children = [];
$joined = $now->modify('first day of this month')->modify('-3 months');
foreach ($families as $i => [$name, $months, $room, $parent, $allergies]) {
    $phone = (string) (9810000000 + $i);
    $parents[$parent] ??= $user(
        $parent,
        $parent === 'Pooja Mehta' ? 'parent@sproutdesk.test' : strtolower(strtok($parent, ' ')) . '@family.test',
        'parent',
        $phone,
    );
    $id = $db->insert('children', [
        'name' => $name,
        'dob' => $now->modify("-$months months")->modify('-' . mt_rand(1, 20) . ' days')->format('Y-m-d'),
        'parent_id' => $parents[$parent],
        'classroom_id' => $rooms[$room]['id'],
        'allergies' => $allergies,
        'monthly_fee_paise' => $rooms[$room]['fee'] * 100,
        'enrolled_on' => $joined->format('Y-m-d'),
    ]);
    $pickup = $db->insert('authorised_pickups', ['child_id' => $id, 'name' => $parent, 'relation' => 'Parent', 'phone' => $phone]);
    if ($i % 3 === 0) {
        $db->insert('authorised_pickups', [
            'child_id' => $id, 'name' => ['Usha Devi', 'Ramesh Kumar', 'Anjali Menon'][$i % 9 / 3],
            'relation' => ['Grandmother', 'Driver', 'Aunt'][$i % 9 / 3], 'phone' => (string) (9820000000 + $i),
        ]);
    }
    $children[] = compact('id', 'name', 'pickup');
}

// Attendance on weekdays since the start of last month
$start = $now->modify('first day of last month');
for ($day = $start; $day->format('Y-m-d') < $now->format('Y-m-d'); $day = $day->modify('+1 day')) {
    if ($day->format('N') > 5) {
        continue;
    }
    foreach ($children as $child) {
        if (mt_rand(1, 100) <= 8) {
            continue;
        }
        $out = mt_rand(1, 100) <= 4
            ? $day->setTime(18, mt_rand(45, 59))
            : $day->setTime(mt_rand(15, 17), mt_rand(0, 59));
        $db->insert('attendance', [
            'child_id' => $child['id'], 'day' => $day->format('Y-m-d'),
            'checked_in_at' => $day->setTime(9, mt_rand(0, 40))->format('Y-m-d H:i:s'), 'checked_in_by' => $teachers[0],
            'checked_out_at' => $out->format('Y-m-d H:i:s'), 'checked_out_by' => $teachers[0],
            'pickup_id' => $child['pickup'], 'late_fee_paise' => $app->attendance::lateFee($out),
        ]);
    }
}

// Today: most children are in, the rest have not arrived
foreach ($children as $i => $child) {
    if ($i % 4 === 3) {
        continue;
    }
    $db->insert('attendance', [
        'child_id' => $child['id'], 'day' => $now->format('Y-m-d'),
        'checked_in_at' => min($now, $now->setTime(9, mt_rand(0, 40)))->format('Y-m-d H:i:s'), 'checked_in_by' => $teachers[0],
    ]);
}

foreach ([[0, 'meal', 'Finished all the dal khichdi and half a banana.'], [0, 'nap', 'Slept from 12:40 to 2:05.'],
    [0, 'activity', 'Loved the water play tray. Please send a spare set of clothes tomorrow.'],
    [10, 'activity', 'Painted with leaves and sorted them by size.'], [10, 'meal', 'Ate roti and sabzi, left the curd.'],
    [4, 'note', 'A little sniffly after lunch. No fever.']] as $n => [$index, $kind, $body]) {
    $db->insert('daily_updates', [
        'child_id' => $children[$index]['id'], 'author_id' => $teachers[$index === 10 ? 2 : 0], 'kind' => $kind, 'body' => $body,
        'created_at' => $now->modify('-' . (60 - $n * 5) . ' minutes')->format('Y-m-d H:i:s'),
    ]);
}

// Bill last month as it would have been billed then, and this month on the 1st
foreach (['first day of last month', 'first day of this month'] as $n => $when) {
    $clock->set($now->modify($when)->format('Y-m-d') . ' 09:30:00');
    $app->billing->generate($clock->now()->format('Y-m'), $admin);
    foreach ($db->all('SELECT * FROM invoices WHERE period = ? ORDER BY id', [$clock->now()->format('Y-m')]) as $i => $invoice) {
        $share = $n === 0 ? 1 : [1, 1, 0, 0.5][$i % 4];
        if ($share > 0) {
            $app->billing->pay($invoice['id'], (int) ($invoice['total_paise'] * $share), ['upi', 'card', 'cash'][$i % 3], "seed-{$invoice['id']}", $admin);
        }
    }
}

foreach ([
    ['Kiaan Bhatt', 13, 'Tanvi Bhatt', 'waitlisted', 12, null, 'We both go back to work in January. Is there an evening option?'],
    ['Aisha Rahman', 21, 'Nadia Rahman', 'visit_booked', 5, 2, null],
    ['Rudra Shetty', 33, 'Prakash Shetty', 'visit_booked', 4, 3, 'He has a mild dust allergy.'],
    ['Mira Chawla', 26, 'Gaurav Chawla', 'new', 1, null, 'Do you follow the play-way method?'],
    ['Advik Jain', 47, 'Sonal Jain', 'new', 0, null, null],
    ['Leela Varghese', 10, 'Anu Varghese', 'waitlisted', 9, null, null],
    ['Samar Gill', 39, 'Preeti Gill', 'closed', 20, null, 'Moving to Pune instead.'],
] as $i => [$child, $months, $parent, $status, $daysAgo, $visitIn, $message]) {
    $db->insert('enquiries', [
        'child_name' => $child, 'dob' => $now->modify("-$months months")->format('Y-m-d'), 'parent_name' => $parent,
        'email' => strtolower(strtok($parent, ' ')) . '@family.test', 'phone' => (string) (9830000000 + $i),
        'message' => $message, 'status' => $status,
        'visit_on' => $visitIn ? $now->modify("+$visitIn days")->format('Y-m-d') : null,
        'created_at' => $now->modify("-$daysAgo days")->format('Y-m-d H:i:s'),
    ]);
}

echo "Demo data ready. Password for every account: sprout-demo\n";
echo "  admin@sproutdesk.test\n  teacher@sproutdesk.test\n  parent@sproutdesk.test\n";
