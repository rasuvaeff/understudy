<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Tests;

use Rasuvaeff\Understudy\Arg;
use Rasuvaeff\Understudy\Codegen\Blueprint;
use Rasuvaeff\Understudy\Codegen\DoubleFactory;
use Rasuvaeff\Understudy\Codegen\MethodSignature;
use Rasuvaeff\Understudy\Codegen\ParameterUnifier;
use Rasuvaeff\Understudy\Codegen\ReturnTypeUnifier;
use Rasuvaeff\Understudy\Codegen\TargetUnifier;
use Rasuvaeff\Understudy\Codegen\TypeRenderer;
use Rasuvaeff\Understudy\Runtime\ContextStack;
use Rasuvaeff\Understudy\Runtime\DoubleState;
use Rasuvaeff\Understudy\Runtime\Forwarder;
use Rasuvaeff\Understudy\Runtime\Ownership;
use Rasuvaeff\Understudy\Runtime\ReferenceSlot;
use Rasuvaeff\Understudy\Runtime\Runtime;
use Rasuvaeff\Understudy\Tests\Fixture\Ref\RealRegistry;
use Rasuvaeff\Understudy\Tests\Fixture\Ref\RealSelfHolder;
use Rasuvaeff\Understudy\Tests\Fixture\Ref\Registry;
use Rasuvaeff\Understudy\Tests\Fixture\Ref\SelfHolder;
use Rasuvaeff\Understudy\Understudy;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Lifecycle\AfterTest;
use Testo\Test;

use function Rasuvaeff\Understudy\when;

#[Test]
#[Covers(TypeRenderer::class)]
#[Covers(Blueprint::class)]
#[Covers(MethodSignature::class)]
#[Covers(Runtime::class)]
#[Covers(Forwarder::class)]
#[Covers(Ownership::class)]
#[Covers(ContextStack::class)]
#[Covers(DoubleState::class)]
#[Covers(ReferenceSlot::class)]
#[Covers(TargetUnifier::class)]
#[Covers(ParameterUnifier::class)]
#[Covers(ReturnTypeUnifier::class)]
#[Covers(DoubleFactory::class)]
final class ByReferenceTest
{
    #[AfterTest]
    public function tearDown(): void
    {
        Understudy::reset();
    }

    // --- Returning by reference ----------------------------------------------

    /**
     * `&values()` promises a reference into something that stays put. A
     * reference to a local would be replaced by the next call, and nothing
     * written through it would survive.
     */
    public function aMutationThroughTheReturnedReferenceSurvives(): void
    {
        $registry = Understudy::for(Registry::class);

        $values = &$registry->values();
        $values['a'] = 1;

        Assert::same($registry->values(), ['a' => 1]);
    }

    /**
     * The slot is seeded with what the mode answered, not left empty: a first
     * read has to see `[]` for an `array` return, the same value any other
     * method would give.
     */
    public function theSlotIsSeededWithTheModesOwnAnswer(): void
    {
        $registry = Understudy::for(Registry::class);

        Assert::same($registry->values(), []);
        Assert::same($registry->names(), []);
    }

    /**
     * Seeded once and then kept. A loose default recomputes an empty value on
     * every call, and writing that back would undo what the caller wrote
     * through the reference it was handed.
     */
    public function aLooseDefaultDoesNotOverwriteWhatWasWritten(): void
    {
        $registry = Understudy::for(Registry::class);

        $values = &$registry->values();
        $values['a'] = 1;

        $registry->values();
        $registry->values();

        Assert::same($registry->values(), ['a' => 1]);
    }

    /**
     * An expectation that only counts the call is not an answer, so it must not
     * replace the slot either.
     */
    public function anExpectationWithoutAnActionLeavesTheSlotAlone(): void
    {
        $registry = Understudy::for(Registry::class);

        $values = &$registry->values();
        $values['a'] = 1;

        \Rasuvaeff\Understudy\expect(static fn(): array => $registry->values())->times(1);

        Assert::same($registry->values(), ['a' => 1]);

        Understudy::verifyAll();
    }

    public function twoReferencesToOneMethodAliasTheSameSlot(): void
    {
        $registry = Understudy::for(Registry::class);

        $first = &$registry->values();
        $first['a'] = 1;
        $second = &$registry->values();
        $second['b'] = 2;

        Assert::same($first, ['a' => 1, 'b' => 2]);
    }

    /**
     * Two by-reference methods on one double are two slots. Sharing one would
     * make writing to `values()` show up in `names()`.
     */
    public function eachMethodHasItsOwnSlot(): void
    {
        $registry = Understudy::for(Registry::class);

        $values = &$registry->values();
        $values['a'] = 1;

        Assert::same($registry->names(), []);
    }

    public function slotsAreNotSharedBetweenDoubles(): void
    {
        $first = Understudy::for(Registry::class);
        $second = Understudy::for(Registry::class);

        $values = &$first->values();
        $values['a'] = 1;

        Assert::same($second->values(), []);
    }

    /**
     * A test that says what the method returns means it, so a configured answer
     * replaces the slot — where a loose default, which recomputes an empty
     * value every time, must not.
     */
    public function aConfiguredAnswerReplacesTheSlot(): void
    {
        $registry = Understudy::for(Registry::class);

        $values = &$registry->values();
        $values['written'] = true;

        when(static fn(): array => $registry->values())->returns(['configured' => true]);

        Assert::same($registry->values(), ['configured' => true]);
    }

    /**
     * The slot is chosen before dispatch, by walking the expectations the way
     * dispatch will — so it has to see the same arguments dispatch will see.
     * With the omitted ones still sentinels, a specification that spells the
     * contract's default answered "nothing configured", the slot kept what the
     * test had written through the reference, and the configured value was
     * quietly not the one that came back.
     */
    public function aConfiguredAnswerReplacesTheSlotOfACallThatOmittedAnArgument(): void
    {
        $registry = Understudy::for(Registry::class);

        when(static fn(): array => $registry->bucket('a', 3))->returns(['configured' => true]);

        $bucket = &$registry->bucket('a');
        $bucket['written'] = true;

        Assert::same($registry->bucket('a'), ['configured' => true]);
    }

    public function aByReferenceCallIsRecordedLikeAnyOther(): void
    {
        $registry = Understudy::for(Registry::class);

        $registry->values();
        $registry->values();

        Assert::same(count(Understudy::calls(static fn(): array => $registry->values())), 2);
    }

    // --- Returning by reference under forwarding ------------------------------

    /** Inline: the double of a class runs the real body on itself. */
    public function aWriteThroughAForwardedReferenceReachesTheInlineState(): void
    {
        $registry = Understudy::for(RealRegistry::class);
        Understudy::forwarding($registry, new RealRegistry());

        $values = &$registry->values();
        $values['added'] = 1;

        Assert::same($registry->count(), 2);
        Assert::same($registry->values(), ['seeded' => true, 'added' => 1]);
    }

    /** Proxy: the double of an interface delegates to the real instance. */
    public function aWriteThroughAForwardedReferenceReachesTheRealInstance(): void
    {
        $real = new RealRegistry();
        $registry = Understudy::for(Registry::class);
        Understudy::forwarding($registry, $real);

        $values = &$registry->values();
        $values['added'] = 1;

        Assert::same($real->values(), ['seeded' => true, 'added' => 1]);
    }

    #[DataProvider('forwardedRegistryProvider')]
    public function aForwardedReferenceFollowsTheArgumentsOfEachCall(string $contract): void
    {
        $registry = Understudy::for($contract);
        Understudy::forwarding($registry, new RealRegistry());

        $first = &$registry->row(1);
        $first['id'] = 'first';
        $second = &$registry->row(2);
        $second['id'] = 'second';

        Assert::same($registry->row(1), ['id' => 'first']);
        Assert::same($registry->row(2), ['id' => 'second']);
    }

    /**
     * A configured answer replaces the slot, and under forwarding the slot is
     * the real object's own storage.
     */
    #[DataProvider('forwardedRegistryProvider')]
    public function aConfiguredAnswerDoesNotOverwriteTheRealState(string $contract): void
    {
        $registry = Understudy::for($contract);
        Understudy::forwarding($registry, new RealRegistry());

        $registry->values();
        when(static fn(): array => $registry->values())->returns(['stub' => true]);

        Assert::same($registry->values(), ['stub' => true]);
        Assert::same($registry->values(), ['stub' => true]);
        Assert::same($registry->count(), 1);

        // the stubbed slot is the double's own again, and a new answer still replaces it
        when(static fn(): array => $registry->values())->returns([]);
        Assert::same($registry->values(), []);
        Assert::same($registry->count(), 1);
    }

    public static function forwardedRegistryProvider(): iterable
    {
        yield 'proxy' => [Registry::class];
        yield 'inline' => [RealRegistry::class];
    }

    public function aForwardedReferenceToTheRealObjectItselfComesBackAsTheDouble(): void
    {
        $real = new RealSelfHolder();
        $holder = Understudy::for(SelfHolder::class);
        Understudy::forwarding($holder, $real);

        Assert::same($holder->self(), $holder);
        Assert::same($holder->self(), $holder);
        Assert::same($real->held, $real);
        Assert::same($real->calls, 2);
    }

    // --- Passing by reference -------------------------------------------------

    /**
     * The log holds two readings of the arguments, because a by-reference one
     * is the caller's variable and whatever answered the call may have written
     * to it. One reading would show a value the caller never passed.
     */
    public function theLogKeepsBothSidesOfAByReferenceArgument(): void
    {
        $registry = Understudy::for(Registry::class);
        Understudy::forwarding($registry, new RealRegistry());

        $slot = 'before';
        $registry->fill($slot, 'after');

        $call = Understudy::calls(static fn() => $registry->fill(Arg::any(), Arg::any()))[0];

        Assert::same($slot, 'after');
        Assert::same($call->args[0], 'before');
        Assert::same($call->argsAfter()[0], 'after');
    }

    /**
     * The snapshot follows nested arrays to a fixed depth and no further:
     * `$a[] = &$a` is legal PHP, and a copy that followed it would not return.
     * Below the cap the reading is a copy; at it, the value is kept as it is.
     */
    public function theSnapshotFollowsNestedArraysToItsCapAndStops(): void
    {
        $registry = Understudy::for(Registry::class);
        Understudy::forwarding($registry, new RealRegistry());

        // Eight levels is the cap: 'shallow' sits inside it, 'deep' beyond it.
        $shallow = ['l1' => ['l2' => ['l3' => 'before']]];
        $deep = ['l1' => ['l2' => ['l3' => ['l4' => ['l5' => ['l6' => ['l7' => ['l8' => ['l9' => 'before']]]]]]]]];

        $rows = ['nested' => ['deep' => 'before'], 'shallow' => $shallow, 'far' => $deep];
        $registry->absorb($rows);

        $call = Understudy::calls(static fn() => $registry->absorb(Arg::any()))[0];

        // Copied: the reading kept the value the call was given.
        Assert::same($call->args[0]['shallow']['l1']['l2']['l3'], 'before');
        Assert::same($call->args[0]['nested']['deep'], 'before');
        // And the reading is the whole structure, not a truncated one.
        Assert::true(\is_array($call->args[0]['far']['l1']['l2']['l3']));
    }

    /**
     * The cap, read where it shows: a reference inside an array is detached when
     * that array is copied, so the array at depth seven is the last one whose
     * references the reading no longer shares, and the one at depth eight is kept
     * as it is.
     */
    public function theCapFallsBetweenTheSeventhAndTheEighthLevel(): void
    {
        $snapshot = new \ReflectionMethod(Runtime::class, 'detached');

        foreach ([0 => false, 7 => false, 8 => true, 9 => true] as $depth => $shared) {
            $leaf = 'before';
            $value = ['reference' => &$leaf];

            for ($level = 0; $level < $depth; $level++) {
                $value = ['inner' => $value];
            }

            /** @var list<array<array-key, mixed>> $copy */
            $copy = $snapshot->invoke(null, [$value]);
            $leaf = 'after';

            $found = $copy[0];

            for ($level = 0; $level < $depth; $level++) {
                $found = $found['inner'];
            }

            Assert::same($found['reference'], $shared ? 'after' : 'before', 'depth ' . $depth);
        }
    }

    /**
     * A method that cannot move its arguments pays nothing for the two
     * readings, so there is only one.
     */
    public function aMethodWithoutReferencesKeepsOneReading(): void
    {
        $registry = Understudy::for(Registry::class);

        $registry->count();

        Assert::null(Understudy::calls(static fn(): int => $registry->count())[0]->argsAfter());
    }

    /**
     * The second reading is taken whichever way the call ended: an answer that
     * wrote through the reference and then threw still wrote. Asserting the
     * value rather than its presence is what keeps a pre-call snapshot from
     * passing for a post-call one.
     */
    public function aThrownCallStillRecordsWhatWasWritten(): void
    {
        $registry = Understudy::for(Registry::class);
        Understudy::forwarding($registry, new RealRegistry());

        when(static fn() => $registry->fill(Arg::any(), Arg::any()))
            ->answers(static function (\Rasuvaeff\Understudy\Invocation $call): never {
                $call->callOriginal();

                throw new \DomainException('after writing');
            });

        $slot = 'before';

        try {
            $registry->fill($slot, 'written');
        } catch (\DomainException) {
            // The outcome is not what this asserts.
        }

        $call = Understudy::calls(static fn() => $registry->fill(Arg::any(), Arg::any()))[0];

        Assert::same($call->args[0], 'before');
        Assert::same($call->argsAfter()[0], 'written');
        Assert::same($slot, 'written');
    }

    /**
     * A reference can sit at any depth inside an array argument. Detaching only
     * the top level would leave a nested row shared, and the "before" reading
     * would change under the answer that wrote to it.
     */
    public function theFirstReadingSurvivesAWriteNestedInsideAnArrayArgument(): void
    {
        $registry = Understudy::for(Registry::class);
        Understudy::forwarding($registry, new RealRegistry());

        $rows = ['nested' => ['deep' => 'before']];
        $registry->absorb($rows);

        $call = Understudy::calls(static fn() => $registry->absorb(Arg::any()))[0];

        Assert::same($rows['nested']['deep'], 'written');
        Assert::same($call->args[0]['nested']['deep'], 'before');
        Assert::same($call->argsAfter()[0]['nested']['deep'], 'written');
    }

    /**
     * The expectation that would answer the call decides whether the slot is
     * replaced, and "would answer" means the dispatcher's own precedence: the
     * newest match wins, and a match without an action is not an answer.
     *
     * The claim overlaps the stub without duplicating it — a literal under a
     * wildcard — because an identical specification is refused outright; the
     * precedence question only exists for specifications that genuinely
     * differ.
     */
    public function aNewerCountingExpectationDoesNotCountAsAConfiguredAnswer(): void
    {
        $registry = Understudy::for(Registry::class);

        when(static fn(): array => $registry->row(Arg::any()))->returns(['stubbed' => true]);

        $values = &$registry->row(5);
        $values['written'] = true;

        \Rasuvaeff\Understudy\expect(static fn(): array => $registry->row(5))->times(1);

        Assert::same($registry->row(5), ['stubbed' => true, 'written' => true]);

        Understudy::verifyAll();
    }
}
