<?php

declare(strict_types=1);

namespace facilo\faro\Core;

/**
 * The days a broken-links number covers: the last seven, or since counting
 * started when that was less than a week ago.
 */
final class CountingPeriod
{
    public function __construct(
        /** Null while counting is off. */
        public readonly ?\DateTimeImmutable $since,
        private readonly \DateTimeImmutable $now,
    ) {
    }

    public function weekAgo(): \DateTimeImmutable
    {
        return $this->now->modify('-7 days');
    }

    public function isFullWeek(): bool
    {
        return $this->since !== null && $this->since <= $this->weekAgo();
    }

    public function start(): \DateTimeImmutable
    {
        return $this->since === null || $this->isFullWeek() ? $this->weekAgo() : $this->since;
    }
}
