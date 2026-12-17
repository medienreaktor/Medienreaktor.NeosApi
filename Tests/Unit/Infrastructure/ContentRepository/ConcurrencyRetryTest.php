<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Unit\Infrastructure\ContentRepository;

use Neos\Api\Infrastructure\ContentRepository\ConcurrencyRetry;
use Neos\EventStore\Exception\ConcurrencyException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ConcurrencyRetryTest extends TestCase
{
    /**
     * @var list<int>
     */
    private array $pauses = [];

    #[Test]
    public function aWriteThatSucceedsRunsOnceWithoutPause(): void
    {
        $attempts = 0;

        $result = ConcurrencyRetry::run(function () use (&$attempts): string {
            $attempts++;
            return 'written';
        }, $this->pause(...));

        self::assertSame('written', $result);
        self::assertSame(1, $attempts);
        self::assertSame([], $this->pauses);
    }

    #[Test]
    public function aWriteThatCollidesOnceRunsAgainAfterARandomPause(): void
    {
        $attempts = 0;

        $result = ConcurrencyRetry::run(function () use (&$attempts): string {
            if (++$attempts === 1) {
                throw new ConcurrencyException('Expected version: 2, actual version: 3.', 1779022349);
            }
            return 'written';
        }, $this->pause(...));

        self::assertSame('written', $result);
        self::assertSame(2, $attempts);
        self::assertCount(1, $this->pauses);
        self::assertGreaterThanOrEqual(50_000, $this->pauses[0]);
        self::assertLessThanOrEqual(100_000, $this->pauses[0]);
    }

    #[Test]
    public function thePauseGrowsWithEachAttempt(): void
    {
        $attempts = 0;

        $result = ConcurrencyRetry::run(function () use (&$attempts): string {
            if (++$attempts < ConcurrencyRetry::ATTEMPTS) {
                throw new ConcurrencyException('attempt ' . $attempts, 1779022349);
            }
            return 'written';
        }, $this->pause(...));

        self::assertSame('written', $result);
        self::assertSame(3, $attempts);
        self::assertCount(2, $this->pauses);
        self::assertGreaterThanOrEqual(100_000, $this->pauses[1]);
        self::assertLessThanOrEqual(200_000, $this->pauses[1]);
    }

    #[Test]
    public function aWriteThatKeepsCollidingThrowsTheLastCollision(): void
    {
        $attempts = 0;

        $thrown = null;
        try {
            ConcurrencyRetry::run(function () use (&$attempts): string {
                $attempts++;
                throw new ConcurrencyException('attempt ' . $attempts, 1779022349);
            }, $this->pause(...));
        } catch (ConcurrencyException $exception) {
            $thrown = $exception;
        }
        self::assertSame('attempt 3', $thrown->getMessage());
        self::assertSame(3, $attempts);
        self::assertCount(2, $this->pauses);
    }

    #[Test]
    public function otherExceptionsAreNotRetried(): void
    {
        $attempts = 0;

        $thrown = null;
        try {
            ConcurrencyRetry::run(function () use (&$attempts): string {
                $attempts++;
                throw new \DomainException('rejected');
            }, $this->pause(...));
        } catch (\DomainException $exception) {
            $thrown = $exception;
        }
        self::assertSame('rejected', $thrown->getMessage());
        self::assertSame(1, $attempts);
        self::assertSame([], $this->pauses);
    }

    private function pause(int $microseconds): void
    {
        $this->pauses[] = $microseconds;
    }
}
