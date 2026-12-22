<?php
declare(strict_types=1);

namespace SproutDesk;

use DateTimeImmutable;

/** The only source of "now", so tests can move time (late pickups, billing months). */
final class Clock
{
    public function __construct(private ?DateTimeImmutable $fixed = null) {}

    public function now(): DateTimeImmutable
    {
        return $this->fixed ?? new DateTimeImmutable();
    }

    public function set(string $time): void
    {
        $this->fixed = new DateTimeImmutable($time);
    }

    public function timestamp(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }

    public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }
}
