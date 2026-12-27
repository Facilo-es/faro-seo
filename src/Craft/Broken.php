<?php

namespace facilo\faro\Craft;

/** The broken-links number, as every screen shows it. */
final class Broken
{
    public function __construct(
        public readonly bool $on,
        public readonly int $count,
        /** Counting covers a full week, so the screens may say "this week". */
        public readonly bool $fullWeek,
        /** The day counting started. */
        public readonly ?\DateTimeImmutable $since,
        /** Rows last seen from here on are the ones counted. */
        public readonly \DateTimeImmutable $start,
    ) {
    }
}
