<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\ContentRepository;

use Neos\EventStore\Exception\ConcurrencyException;

/**
 * Runs a write to the content repository again if another request wrote to the same content stream meanwhile
 * (ConcurrencyException: the version the command was decided on is no longer the stream's), e.g. two writes of the
 * Neos Studio to one personal workspace that overlap, or two editors publishing to live at once
 *
 * The content repository commits a command's events all or none, so an attempt that collided wrote nothing, and the
 * next one decides again on the content as it is then. Only the version the command handler reads comes from the
 * projection, which the other request updates after its commit: each further attempt waits for that first, a random
 * pause that grows with the attempt (50 to 100 ms, then 100 to 200 ms), so that requests that collided don't collide
 * again at the same moment. At most ATTEMPTS attempts: after that the workspace is under constant contention, the
 * last ConcurrencyException is thrown and the caller answers it (a 409 the client may retry)
 *
 * A command hook's follow-up commands run after the command is committed. If one of them collides, the command is
 * sent again as well, which the content repository either applies with the same values or rejects (e.g. a node with
 * that aggregate id exists already), as the commands of Neos.Api have fixed ids
 *
 * @internal
 */
final class ConcurrencyRetry
{
    public const int ATTEMPTS = 3;

    /**
     * The pause before the second attempt, doubled before each further one
     */
    public const int MIN_PAUSE_MICROSECONDS = 50_000;

    public const int MAX_PAUSE_MICROSECONDS = 100_000;

    /**
     * @template T
     * @param \Closure(): T $write
     * @param-immediately-invoked-callable $write
     * @param (\Closure(int): void)|null $pause waits the given microseconds, usleep() if left out
     * @return T
     * @throws ConcurrencyException if the last attempt collides as well
     */
    public static function run(\Closure $write, ?\Closure $pause = null): mixed
    {
        for ($attempt = 1;; $attempt++) {
            try {
                return $write();
            } catch (ConcurrencyException $exception) {
                if ($attempt >= self::ATTEMPTS) {
                    throw $exception;
                }
                $factor = 2 ** ($attempt - 1);
                $microseconds = random_int(self::MIN_PAUSE_MICROSECONDS * $factor, self::MAX_PAUSE_MICROSECONDS * $factor);
                $pause !== null ? $pause($microseconds) : usleep($microseconds);
            }
        }
    }
}
