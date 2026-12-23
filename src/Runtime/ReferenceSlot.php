<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Runtime;

/**
 * The storage a by-reference return points into.
 *
 * A method declared `&method()` promises the caller a reference to something
 * that outlives the call, so it cannot point at a local — the next call would
 * replace it and nothing written through it would survive. It points here
 * instead: one holder per double per method, owned by the double's state.
 *
 * Under forwarding it holds the reference the real method returned instead, so
 * a write through it reaches the real object.
 *
 * A plain object with a public property, rather than a reference handed back
 * through the runtime: the generated method and {@see bind()} are the only code
 * that takes a reference.
 *
 * @internal
 */
final class ReferenceSlot
{
    public mixed $value = null;

    /**
     * Calls a by-reference method and keeps the reference it returned.
     *
     * @param list<mixed> $args
     */
    public static function bind(\Closure $method, array $args): self
    {
        $slot = new self();
        self::pass($slot->point(...), $method, $args);

        return $slot;
    }

    /**
     * The receiver takes its parameter by reference, and PHP hands it the very
     * reference a by-reference method returned. Neither fact is in the types:
     * a callable type cannot say either.
     *
     * @param list<mixed> $args
     */
    private static function pass(callable $receiver, \Closure $method, array $args): void
    {
        $receiver($method(...$args));
    }

    private function point(mixed &$target): void
    {
        $this->value = &$target;
    }
}
