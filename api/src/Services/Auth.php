<?php
declare(strict_types=1);

namespace SproutDesk\Services;

use SproutDesk\Clock;
use SproutDesk\Database;
use SproutDesk\Http\HttpError;

final class Auth
{
    private const MAX_FAILURES = 5;
    private const LOCK_WINDOW = '-15 minutes';
    private const SESSION_LENGTH = '+12 hours';

    public function __construct(private readonly Database $db, private readonly Clock $clock) {}

    public function login(string $email, string $password): array
    {
        $since = $this->clock->now()->modify(self::LOCK_WINDOW)->format('Y-m-d H:i:s');
        $failures = $this->db->value(
            'SELECT COUNT(*) FROM failed_logins WHERE email = ? AND attempted_at > ?',
            [$email, $since],
        );
        if ($failures >= self::MAX_FAILURES) {
            throw new HttpError(429, 'Too many failed attempts. Try again in 15 minutes.');
        }

        $user = $this->db->one('SELECT * FROM users WHERE email = ?', [$email]);
        // Hash even when the email is unknown, so response time does not reveal who has an account.
        $hash = $user['password_hash'] ?? self::unknownUserHash();
        if (!password_verify($password, $hash) || $user === null) {
            $this->db->insert('failed_logins', ['email' => $email, 'attempted_at' => $this->clock->timestamp()]);
            throw new HttpError(401, 'That email and password do not match.');
        }

        $this->db->run('DELETE FROM failed_logins WHERE email = ?', [$email]);
        $this->db->run('DELETE FROM sessions WHERE expires_at < ?', [$this->clock->timestamp()]);

        $token = bin2hex(random_bytes(32));
        $this->db->insert('sessions', [
            'token_hash' => hash('sha256', $token),
            'user_id' => $user['id'],
            'expires_at' => $this->clock->now()->modify(self::SESSION_LENGTH)->format('Y-m-d H:i:s'),
        ]);

        return ['token' => $token, 'user' => self::publicFields($user)];
    }

    public function userFor(?string $token): array
    {
        $user = $token === null ? null : $this->db->one(
            'SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.expires_at > ?',
            [hash('sha256', $token), $this->clock->timestamp()],
        );

        return $user ? self::publicFields($user) : throw new HttpError(401, 'Sign in to continue.');
    }

    public function logout(string $token): void
    {
        $this->db->run('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $token)]);
    }

    /** Changes the password and signs out every other device. */
    public function changePassword(int $userId, string $current, string $new, string $token): void
    {
        $hash = $this->db->value('SELECT password_hash FROM users WHERE id = ?', [$userId]);
        if (!password_verify($current, $hash)) {
            throw new HttpError(422, 'Some details need fixing.', ['current_password' => 'That is not your current password.']);
        }
        $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $userId]);
        $this->db->run('DELETE FROM sessions WHERE user_id = ? AND token_hash <> ?', [$userId, hash('sha256', $token)]);
    }

    private static function publicFields(array $user): array
    {
        return ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
    }

    private static function unknownUserHash(): string
    {
        static $hash = null;

        return $hash ??= password_hash('no such user', PASSWORD_DEFAULT);
    }
}
