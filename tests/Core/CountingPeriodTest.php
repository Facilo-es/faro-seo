<?php

declare(strict_types=1);

namespace facilo\faro\tests\Core;

use facilo\faro\Core\CountingPeriod;
use PHPUnit\Framework\TestCase;

final class CountingPeriodTest extends TestCase
{
    private function period(?string $since): CountingPeriod
    {
        $utc = new \DateTimeZone('UTC');
        return new CountingPeriod($since === null ? null : new \DateTimeImmutable($since, $utc), new \DateTimeImmutable('2026-12-27 12:00:00', $utc));
    }

    public function testFirstDayStartsWhereCountingStarted(): void
    {
        $p = $this->period('2026-12-27 09:00:00');
        self::assertFalse($p->isFullWeek());
        self::assertSame('2026-12-27 09:00:00', $p->start()->format('Y-m-d H:i:s'));
    }

    public function testAFullWeekNeedsSevenWholeDays(): void
    {
        self::assertFalse($this->period('2026-12-20 12:00:01')->isFullWeek());
        self::assertTrue($this->period('2026-12-20 12:00:00')->isFullWeek());
    }

    public function testAfterAWeekOnlyTheLastSevenDaysCount(): void
    {
        $p = $this->period('2026-10-01 00:00:00');
        self::assertTrue($p->isFullWeek());
        self::assertSame('2026-12-20 12:00:00', $p->start()->format('Y-m-d H:i:s'));
    }

    public function testNothingIsAFullWeekWhileCountingIsOff(): void
    {
        self::assertFalse($this->period(null)->isFullWeek());
    }
}
