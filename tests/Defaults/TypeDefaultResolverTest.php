<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Tests\Defaults;

use Rasuvaeff\Understudy\Codegen\DnfType;
use Rasuvaeff\Understudy\Codegen\MethodSignature;
use Rasuvaeff\Understudy\Defaults\TypeDefaultResolver;
use Rasuvaeff\Understudy\Exception\NoDefaultValue;
use Rasuvaeff\Understudy\Runtime\RuntimeContext;
use Rasuvaeff\Understudy\Tests\Fixture\Cls\SealedLedger;
use Rasuvaeff\Understudy\Tests\Fixture\Def\Audited;
use Rasuvaeff\Understudy\Tests\Fixture\Def\Timestamped;
use Rasuvaeff\Understudy\Tests\Fixture\FluentBuilder;
use Rasuvaeff\Understudy\Tests\Fixture\Unify\SelfReturn;
use Rasuvaeff\Understudy\Tests\Fixture\Wire\Repository;
use Rasuvaeff\Understudy\Understudy;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(TypeDefaultResolver::class)]
#[Covers(MethodSignature::class)]
#[Covers(NoDefaultValue::class)]
#[Covers(DnfType::class)]
final class TypeDefaultResolverTest
{
    #[DataProvider('safeDefaultProvider')]
    public function returnsATypeSafeDefault(string $returnType, mixed $expected): void
    {
        Assert::same(TypeDefaultResolver::forSignature('Contract', $this->signature($returnType), 'method', new RuntimeContext()), $expected);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function safeDefaultProvider(): iterable
    {
        yield 'void' => ['void', null];
        yield 'mixed' => ['mixed', null];
        yield 'null' => ['null', null];
        yield 'nullable shorthand' => ['?string', null];
        yield 'bool' => ['bool', false];
        yield 'false' => ['false', false];
        yield 'true' => ['true', true];
        yield 'int' => ['int', 0];
        yield 'float' => ['float', 0.0];
        yield 'string' => ['string', ''];
        yield 'array' => ['array', []];
        yield 'iterable' => ['iterable', []];
        yield 'union containing null' => ['string|null', null];
        yield 'union without null takes the first branch' => ['string|int', ''];
    }

    public function objectDefaultIsAnEmptyStdClass(): void
    {
        $value = TypeDefaultResolver::forSignature('Contract', $this->signature('object'), 'method', new RuntimeContext());

        Assert::instanceOf($value, \stdClass::class);
    }

    public function generatorDefaultIsAnEmptyGeneratorNotAnArray(): void
    {
        // `[]` would violate a declared `: Generator`.
        $value = TypeDefaultResolver::forSignature('Contract', $this->signature('Generator'), 'method', new RuntimeContext());

        Assert::instanceOf($value, \Generator::class);
        Assert::same(iterator_to_array($value), []);
    }

    public function traversableDefaultIsAnEmptyIterator(): void
    {
        $value = TypeDefaultResolver::forSignature('Contract', $this->signature('Traversable'), 'method', new RuntimeContext());

        Assert::instanceOf($value, \EmptyIterator::class);
    }

    public function callableDefaultIsInvokable(): void
    {
        $value = TypeDefaultResolver::forSignature('Contract', $this->signature('callable'), 'method', new RuntimeContext());

        Assert::true(is_callable($value));
    }

    public function aUnionFallsBackToTheFirstBranchWithASafeDefault(): void
    {
        // `Book|string` must answer `''` rather than failing on `Book`.
        Assert::same(
            TypeDefaultResolver::forSignature('Contract', $this->signature('\\DateTimeImmutable|string'), 'method', new RuntimeContext()),
            '',
        );
    }

    public function aBranchIsMatchedExactlyNotAsASubstring(): void
    {
        // A class whose name merely contains "null" is not a null branch, and
        // a union of two such classes has no safe default at all.
        Expect::exception(NoDefaultValue::class);

        TypeDefaultResolver::forSignature('Contract', $this->signature('\\NullableThing|\\AnnullableThing'), 'method', new RuntimeContext());
    }

    public function anIntersectionBranchSurvivesUnionSplitting(): void
    {
        // `(A&B)|null` has two branches, not three.
        Assert::null(
            TypeDefaultResolver::forSignature('Contract', $this->signature('(\\A&\\B)|null'), 'method', new RuntimeContext()),
        );
    }

    /**
     * `: static` names the receiver, and the receiver is the double — so the
     * double is a valid answer and no invention is needed. It used to refuse,
     * which made a fluent contract unusable without a stub for every link of
     * the chain.
     */
    public function staticAnswersWithTheDoubleItself(): void
    {
        $double = new \stdClass();

        Assert::same(
            TypeDefaultResolver::forSignature(
                'Contract',
                $this->signature('static'),
                'method',
                new RuntimeContext(),
                nested: false,
                double: $double,
            ),
            $double,
        );
    }

    /**
     * With no double in hand there is nothing `static` could mean — a hooked
     * property's type resolves through this same table, and refusing is what
     * the whole table does when it has no safe answer.
     */
    public function staticWithoutADoubleStillHasNoSafeDefault(): void
    {
        Expect::exception(NoDefaultValue::class);

        TypeDefaultResolver::forSignature('Contract', $this->signature('static'), 'method', new RuntimeContext());
    }

    /**
     * The same claim through a real double, because the resolver is only half
     * of it: the generated method has to declare `static` for the answer to
     * satisfy PHP's own return check, and a chain has to keep working past
     * the first link.
     */
    public function aFluentContractChainsWithoutAStubPerLink(): void
    {
        $double = Understudy::for(FluentBuilder::class);

        Assert::same($double->with(1)->with(2)->with(3), $double);
        Assert::same($double->build(), '');

        Understudy::reset();
    }

    public function anUnknownSignatureAnswersWithNull(): void
    {
        Assert::null(TypeDefaultResolver::forSignature('Contract', null, 'method', new RuntimeContext()));
    }

    public function anArbitraryClassHasNoSafeDefault(): void
    {
        // Running someone else's constructor to invent a value, or handing back
        // an object whose constructor was skipped, are both worse than saying
        // there is nothing safe to return.
        Expect::exception(NoDefaultValue::class)
            ->withMessageContaining('no safe default')
            ->withMessageContaining('when(fn () => $double->method(...))->returns(...)');

        TypeDefaultResolver::forSignature('Contract', $this->signature('\\DateTimeImmutable'), 'method', new RuntimeContext());
    }


    public function aQualifiedClassNameResolvesLikeItsShortName(): void
    {
        // Signatures render class types with a leading backslash, so the
        // resolver has to strip it before matching.
        Assert::instanceOf($this->resolve('\Generator'), \Generator::class);
        Assert::instanceOf($this->resolve('\Traversable'), \EmptyIterator::class);
        Assert::instanceOf($this->resolve('\Iterator'), \EmptyIterator::class);
        Assert::instanceOf($this->resolve('\ArrayIterator'), \ArrayIterator::class);
        Assert::instanceOf($this->resolve('\Closure'), \Closure::class);
    }

    public function anIteratorDefaultIsAnEmptyIterator(): void
    {
        Assert::instanceOf($this->resolve('Iterator'), \EmptyIterator::class);
    }

    public function anArrayIteratorDefaultIsItsOwnEmptyInstance(): void
    {
        // `\EmptyIterator` is not an `\ArrayIterator`, so the narrower type
        // needs its own default.
        $value = $this->resolve('ArrayIterator');

        Assert::instanceOf($value, \ArrayIterator::class);
        Assert::same(iterator_to_array($value), []);
    }

    public function aClosureDefaultIsAClosure(): void
    {
        Assert::instanceOf($this->resolve('Closure'), \Closure::class);
    }

    public function aDnfUnionSplitsOnTheTopLevelOnly(): void
    {
        // `(A&B)|null` is two branches: splitting inside the parentheses
        // would leave `(A` and `B)` as types nobody can default.
        Assert::null($this->resolve('(\ArrayObject&\Countable)|null'));
    }

    public function aDnfUnionWithoutNullFallsBackToTheBranchThatHasADefault(): void
    {
        Assert::same($this->resolve('(\ArrayObject&\Countable)|string'), '');
    }

    private function resolve(string $returnType): mixed
    {
        return TypeDefaultResolver::forSignature('Contract', $this->signature($returnType), 'method', new RuntimeContext());
    }

    public function aNullableShorthandStillAnswersAFactoryRegisteredForTheType(): void
    {
        $context = new RuntimeContext();
        $registered = new \ArrayObject();
        $context->defaultFactories()->register(\ArrayObject::class, static fn(): \ArrayObject => $registered);

        Assert::same(
            TypeDefaultResolver::forSignature('Contract', $this->signature('?ArrayObject'), 'method', $context),
            $registered,
        );
    }

    public function aBranchThatCannotBeDoubledIsSkippedNotFatal(): void
    {
        // `SealedLedger` has a final method: refused by the factory with
        // `UnsupportedTarget`, which the union treats like any other branch with
        // no safe default.
        Assert::same(
            TypeDefaultResolver::forSignature('Contract', $this->signature('\\' . SealedLedger::class . '|string'), 'method', new RuntimeContext()),
            '',
        );
    }

    public function aUnionOfBranchesWithNoSafeDefaultNamesTheWholeType(): void
    {
        Expect::exception(NoDefaultValue::class)->withMessageContaining('\\DateTimeImmutable|\\DateTimeZone');

        TypeDefaultResolver::forSignature('Contract', $this->signature('\\DateTimeImmutable|\\DateTimeZone'), 'method', new RuntimeContext());
    }

    #[DataProvider('intersectionProvider')]
    public function anIntersectionIsADoubleOfEveryContractItNames(string $returnType): void
    {
        $value = TypeDefaultResolver::forSignature('Contract', $this->signature($returnType), 'method', new RuntimeContext());

        Assert::instanceOf($value, Repository::class);
        Assert::instanceOf($value, \Countable::class);
    }

    /** The depth limit of one holds for an intersection as for a single class. */
    #[DataProvider('intersectionProvider')]
    public function aNestedDoubleDoesNotInventAnIntersection(string $returnType): void
    {
        Expect::exception(NoDefaultValue::class);

        TypeDefaultResolver::forSignature('Contract', $this->signature($returnType), 'method', new RuntimeContext(), nested: true);
    }

    /**
     * `self` names the contract, on every PHP version: 8.3 and 8.4 hand the
     * bare keyword over in Reflection, and it used to have no default there.
     */
    public function selfAnswersWithANestedDoubleOfTheContract(): void
    {
        $double = Understudy::for(SelfReturn::class);

        $copy = $double->copy();

        Assert::instanceOf($copy, SelfReturn::class);
        Assert::false($copy === $double);

        Expect::exception(NoDefaultValue::class);
        $copy->copy();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function intersectionProvider(): iterable
    {
        $repository = Repository::class;

        yield 'plain' => [$repository . '&Countable'];
        yield 'qualified with a leading backslash' => ['\\' . $repository . '&\\Countable'];
        yield 'padded with spaces' => ['  ' . $repository . '  &  Countable  '];
        yield 'with an empty operand' => [$repository . '&Countable&'];
        yield 'as the only branch of a DNF union' => ['(' . $repository . '&Countable)|(' . Audited::class . '&' . Timestamped::class . ')'];
    }

    public function aDnfUnionTriesEachIntersectionUntilOneCanBeDoubled(): void
    {
        $value = TypeDefaultResolver::forSignature(
            'Contract',
            $this->signature('(\\DateTimeImmutable&\\Countable)|(' . Repository::class . '&\\Countable)'),
            'method',
            new RuntimeContext(),
        );

        Assert::instanceOf($value, Repository::class);
        Assert::instanceOf($value, \Countable::class);
    }

    public function aDnfUnionWhoseIntersectionsCannotBeDoubledNamesTheType(): void
    {
        Expect::exception(NoDefaultValue::class)->withMessageContaining('(\\DateTimeImmutable&\\Countable)|(\\DateTimeZone&\\Countable)');

        TypeDefaultResolver::forSignature(
            'Contract',
            $this->signature('(\\DateTimeImmutable&\\Countable)|(\\DateTimeZone&\\Countable)'),
            'method',
            new RuntimeContext(),
        );
    }

    #[DataProvider('untypedPropertyProvider')]
    public function anUntypedPropertyAnswersNull(?string $type): void
    {
        Assert::null(TypeDefaultResolver::forPropertyType('Contract', $type, 'name', new RuntimeContext()));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function untypedPropertyProvider(): iterable
    {
        yield 'no type at all' => [null];
        yield 'an empty type' => [''];
    }

    public function anIntersectionOfNothingNamesTheType(): void
    {
        Expect::exception(NoDefaultValue::class)->withMessageContaining('`&`');

        TypeDefaultResolver::forSignature('Contract', $this->signature('&'), 'method', new RuntimeContext());
    }

    private function signature(string $returnType): MethodSignature
    {
        return new MethodSignature(
            name: 'method',
            parameters: '',
            arguments: '[]',
            returnType: $returnType,
            returnsNever: false,
            returnsVoid: $returnType === 'void',
            returnsReference: false,
        );
    }
}
