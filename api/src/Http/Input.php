<?php
declare(strict_types=1);

namespace SproutDesk\Http;

use DateTimeImmutable;

/**
 * Reads and validates request fields. Problems are collected, so a form gets
 * every message at once; call check() before using the values.
 */
final class Input
{
    private array $errors = [];

    public function __construct(private readonly array $data) {}

    public function text(string $key, int $max, bool $required = true): ?string
    {
        $value = $this->data[$key] ?? null;
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return $required ? $this->fail($key, 'Fill this in.') : null;
        }

        return mb_strlen($value) > $max ? $this->fail($key, "Keep this under $max characters.") : $value;
    }

    public function email(string $key): ?string
    {
        $value = $this->text($key, 190);
        if ($value === null) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL)
            ? strtolower($value)
            : $this->fail($key, 'Enter a valid email address.');
    }

    public function phone(string $key): ?string
    {
        $value = $this->text($key, 20);
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/[\s-]/', '', $value);

        return preg_match('/^(\+91)?[6-9]\d{9}$/', $digits)
            ? $digits
            : $this->fail($key, 'Enter a 10-digit mobile number.');
    }

    public function date(string $key): ?string
    {
        $value = $this->text($key, 10);
        if ($value === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        // The round trip rejects dates like 2026-02-31, which PHP would roll over.
        return $date && $date->format('Y-m-d') === $value ? $value : $this->fail($key, 'Enter a valid date.');
    }

    public function month(string $key): ?string
    {
        $value = $this->text($key, 7);
        if ($value === null) {
            return null;
        }

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $value) ? $value : $this->fail($key, 'Enter a month as YYYY-MM.');
    }

    public function int(string $key, int $min, int $max): ?int
    {
        $value = filter_var($this->data[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            return $this->fail($key, "Enter a whole number from $min to $max.");
        }

        return $value;
    }

    public function choice(string $key, array $allowed): ?string
    {
        $value = $this->data[$key] ?? null;

        return in_array($value, $allowed, true) ? $value : $this->fail($key, 'Choose one of: ' . implode(', ', $allowed) . '.');
    }

    public function fail(string $key, string $message): null
    {
        $this->errors[$key] ??= $message;

        return null;
    }

    public function check(): void
    {
        if ($this->errors) {
            throw new HttpError(422, 'Some details need fixing.', $this->errors);
        }
    }
}
