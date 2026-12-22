<?php
declare(strict_types=1);

use SproutDesk\App;
use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\Request;

/** A fresh centre for each test: one room with two seats, one user per role. */
final class Harness
{
    public readonly App $app;
    public readonly Database $db;
    public readonly Clock $clock;
    public array $tokens = [];
    public array $users = [];
    public int $room;

    public function __construct()
    {
        $this->db = Database::connect(self::databaseName());
        $this->db->loadSchema();
        $this->clock = new Clock();
        $this->clock->set('2026-03-10 10:00:00');
        $this->app = new App($this->db, $this->clock);

        foreach (['admin', 'teacher', 'parent', 'other_parent'] as $name) {
            $this->users[$name] = $this->db->insert('users', [
                'name' => ucfirst($name), 'email' => "$name@example.test", 'role' => $name === 'other_parent' ? 'parent' : $name,
                'password_hash' => password_hash('correct horse', PASSWORD_BCRYPT, ['cost' => 4]), 'created_at' => $this->clock->timestamp(),
            ]);
            $this->tokens[$name] = $this->app->auth->login("$name@example.test", 'correct horse')['token'];
        }
        $this->room = $this->addRoom('Playgroup', 2);
        $this->db->insert('classroom_teachers', ['classroom_id' => $this->room, 'user_id' => $this->users['teacher']]);
    }

    public static function databaseName(): string
    {
        return getenv('DB_TEST_NAME') ?: 'sproutdesk_test';
    }

    public function addRoom(string $name, int $capacity): int
    {
        return $this->db->insert('classrooms', [
            'name' => $name, 'min_age_months' => 18, 'max_age_months' => 30, 'capacity' => $capacity, 'children_per_teacher' => 5,
        ]);
    }

    public function addChild(string $parent = 'parent', array $changes = []): int
    {
        return $this->db->insert('children', $changes + [
            'name' => 'Test Child', 'dob' => '2024-03-01', 'parent_id' => $this->users[$parent],
            'classroom_id' => $this->room, 'monthly_fee_paise' => 10_000_00, 'enrolled_on' => '2026-01-01',
        ]);
    }

    public function addPickup(int $child, string $name = 'Nani'): int
    {
        return $this->db->insert('authorised_pickups', ['child_id' => $child, 'name' => $name, 'relation' => 'Grandmother', 'phone' => '9876543210']);
    }

    public function addEnquiry(string $email = 'new@example.test', array $changes = []): int
    {
        return $this->db->insert('enquiries', $changes + [
            'child_name' => 'New Child', 'dob' => '2024-03-01', 'parent_name' => 'New Parent',
            'email' => $email, 'phone' => '9876543210', 'created_at' => $this->clock->timestamp(),
        ]);
    }

    /** Sends a request as a role (null = signed out), checks the status and returns the data. */
    public function call(int $expected, ?string $as, string $method, string $path, array $body = [], array $query = []): array
    {
        $response = $this->app->handle(new Request($method, $path, $query, $body, $as ? $this->tokens[$as] : null));
        $data = json_decode(json_encode($response->data), true);
        if ($response->status !== $expected) {
            throw new RuntimeException("$method $path: expected $expected, got {$response->status} " . json_encode($data));
        }

        return $data;
    }

    public function same(mixed $expected, mixed $actual, string $what = 'value'): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException("$what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }
}
