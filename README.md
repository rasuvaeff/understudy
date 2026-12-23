# rasuvaeff/understudy

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/understudy/v)](https://packagist.org/packages/rasuvaeff/understudy)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/understudy/downloads)](https://packagist.org/packages/rasuvaeff/understudy)
[![Build](https://github.com/rasuvaeff/understudy/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/understudy/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/understudy/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/understudy/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/understudy/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/understudy/php)](https://packagist.org/packages/rasuvaeff/understudy)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[![Documentation](https://img.shields.io/badge/docs-rasuvaeff.github.io-1E1B2E.svg)](https://rasuvaeff.github.io/understudy/)
[Русская версия](README.ru.md)

**Documentation:** <https://rasuvaeff.github.io/understudy/> — the guide, the
migration guides from Mockery and PHPUnit, a cookbook of real incidents, and a
generated API reference for all five packages.

Test double library for PHP where the call you configure is a **real call**:

```php
when(fn () => $repository->find(123))->returns($book);
```

No method-name strings, so refactoring and IDE navigation work without a
plugin, and a typo in a method name cannot happen. No service methods on the
double either — every one of them would be a name the doubled contract can no
longer use.

> Using an AI coding assistant? [llms.txt](llms.txt) is a compact API reference
> written for it.

## Why another one

| | Understudy | Mockery / PHPUnit / double |
|---|---|---|
| Specifying a call | a real call in a closure | a method-name string |
| Members added to the double | none | `shouldReceive`, `expects`, `allows`, … |
| Test runner | any (thin adapters) | tied to PHPUnit/Pest, or none |
| Fibers | one context per fiber | shared static state |

The call-closure form comes from [MockK](https://mockk.io) (Kotlin),
[FakeItEasy](https://fakeiteasy.github.io) and [moq](https://github.com/moq/moq)
(C#), and [mocktail](https://pub.dev/packages/mocktail) (Dart). No PHP library
had it.

## Migrating from Mockery

No aliases and no converter — the table maps the verb you know to the shape
here. Two rows are traps, marked ⚠.

| Mockery | Understudy | Notes |
|---|---|---|
| `Mockery::mock(BookRepository::class)` | `Understudy::for(BookRepository::class)` | |
| `$mock->shouldReceive('find')` | `when(fn () => $mock->find(...))` | a real call; no method-name string |
| `->once()` / `->twice()` / `->times(3)` | `expect(fn () => ...)->times(3)` | an `expect()` is checked by `verifyAll()` / the adapter |
| `->atLeast()->once()` | `expect(...)->times(1, null)` | |
| `->andReturn($book)` | `->returns($book)` | |
| `->andReturnUsing(fn ...)` | `->answers(fn (Invocation $i) => ...)` | arguments come from `$i->args` |
| `->andThrow(new NotFound())` | `->throws(new NotFound())` | |
| `->with(123, Mockery::any())` | inside the closure: `find(123, Arg::any())` | |
| `Mockery::on(fn ($x) => ...)` | `Arg::satisfies(fn ($x) => ...)` | |
| `->withArgs(fn ($from, $to) => ...)` | `->where(fn ($from, $to) => ...)` | a joint constraint over the whole argument list — see Stubbing |
| `$mock->shouldNotHaveReceived('save')` | `verify(fn () => $mock->save(...), never: true)` | `Understudy::unused($mock)` when the double must not have been touched at all |
| `$mock->shouldHaveReceived('save')` | `verify(fn () => $mock->save(...))` | after the fact; add `nothingElse()` — see below |
| `Mockery::close()` | adapter's `reset()`, or your own teardown | |
| `->makePartial()` / `Mockery::spy($real)` | `Understudy::delegate(Contract::class, $real)` + stubs on top | a stub wins, everything else runs for real — and is recorded |
| `->withAnyArgs()` | inside the closure: `method(Arg::rest())` | also the escape from spelling a wide signature: `method('svc', Arg::rest())` |
| `Mockery::capture($x)` | `Arg::captor(X::class)` + `$captor->capture()` | `last()`/`all()` are typed through the class-string — no `instanceof` at the read site |
| ⚠ `->shouldReceive(...)->once()` used as setup | `when(...)->returns(...)` | a `when()` is permission, not a claim — if you only needed a value, `expect()` would make incidental setup a failing test |
| ⚠ a spy counting every call | `expect()` + `Understudy::nothingElse($mock)` | `expect()` counts only calls matching **its** arguments; without `nothingElse()` a second call with different arguments passes — a hand-rolled counter caught it, the migration must not lose it |

## Performance

Against Mockery 1.6.15, Prophecy 1.26.1 and PHPUnit 12.5.36 on PHP 8.5.6.
Filtered means, three runs; understudy is the baseline. Full methodology, raw
tables and the environment in [perf/README.md](perf/README.md).

| | understudy | Mockery | Prophecy | PHPUnit |
|---|---|---|---|---|
| build a double (1-method contract) | **2.69µs** | +148% | +497% | +102%¹ |
| build a double (8-method contract) | **2.67µs** | +149% | +478% | +104%¹ |
| stub: build, stub, one call, tear down | 12.8µs | −8% | +33% | **−34%**¹ |
| mock: build, expect, call, verify | 16.0µs | −16% | +89% | **−41%**² |
| marginal cost of one call to a stub | 1.02µs | 1.62µs | 1.50µs | **0.70µs**¹ |
| added to process start (cold) | **1.00×** | 0.96× | 2.69× | 2.91³ |
| retained per live double | **571–586 B** | 513 B | ~8.5 KB | ~1.25 KB |

¹ `createStub()` ² `createMock()` ³ a ratio rather than milliseconds: cold start
moves far more between runs than its ratios do.

Understudy builds doubles about two and a half times cheaper than the next
fastest. It does **not** win everywhere: PHPUnit is ahead on both stub and mock
scenarios end to end — it dispatches a call in 0.70µs against understudy's
1.02µs, and Mockery is marginally faster on cold start in this release run.

**Building a double costs more than it did**, 2.69µs against 1.28µs in the
figures published with 0.1.x. Those figures were taken at a commit *before*
0.1.0 and described no released version: a regression landed between them and
the first tag, and has been shipping since. It is bisected and documented in
[perf/README.md](perf/README.md); an attempt to remove it moved the cost
elsewhere and was reverted.

These numbers are informational and gate nothing. Regenerate them with `make
perf` before quoting them anywhere.

## Requirements

- PHP 8.3 – 8.6
- `ext-tokenizer`

No runtime dependencies beyond that (`ext-mbstring` is not needed — failure
messages count characters through PCRE, which cannot be disabled).

## Installation

```bash
composer require --dev rasuvaeff/understudy
```

## Usage

### Creating a double

```php
use Rasuvaeff\Understudy\Understudy;

$repository = Understudy::for(BookRepository::class);
```

`for()` returns the contract's own type, so your IDE and static analyser treat
`$repository` as a `BookRepository`. Several interfaces can be combined:

```php
$double = Understudy::for(BookRepository::class, Countable::class);
```

Understudy unifies compatible signatures across those interfaces: parameter
types are widened, return types use the narrowest compatible declaration or a
synthesised interface intersection, and named arguments follow the first
(primary) interface. What cannot be unified faithfully is refused with
`UnsupportedTarget` rather than approximated — one target taking a parameter by
reference and another by value, and two targets declaring the same optional
parameter with different defaults. A default is part of what a call logs, so
picking one of two would make the other's omitted argument record a value its
contract never declares. Static contract methods exist on the generated class so
the interface can be implemented, but calling one raises
`InvalidCallSpecification`: a static call has no double instance to own its
state.

A class can be the first target, with interfaces after it:

```php
$repository = Understudy::for(DoctrineBookRepository::class, Countable::class);
```

What a class double does and does not do:

| | |
|---|---|
| the target's constructor | never runs — the double is built without it, so no side effect of construction reaches your test |
| public and protected methods | overridden and dispatched; a protected one shows up in the transcript and under strict mode, but PHP's own visibility keeps it out of a setup closure |
| private and static methods | untouched — the target keeps them, because there is no instance state to intercept |
| the destructor | replaced with an empty one, so nothing is torn down that was never built |
| writable public properties | a declared default is kept; everything else starts at an empty value of its type — including a property **promoted** through the constructor, because the constructor is skipped, so `$double->promoted` differs from the real object. Object-typed, hooked, `final`, `readonly` and `private(set)` ones are left uninitialized, and reading one raises PHP's own error |
| `clone` | produces a double of its own: same contracts, no expectations, no call log, owned by the context that cloned it |

A `readonly` target produces a `readonly` double, which PHP requires and which
costs nothing — the double declares no properties of its own.

Some targets are refused before anything is generated, each with the reason and
what to do instead: a `final` class, a class with a non-private `final` instance
method, an enum, a trait, an internal class, an anonymous class, and any class
that is not the first target. A double that cannot intercept every method would
run the target's real code against an object whose constructor never ran, which
is worse than not building it at all.

The same goes for what PHP itself forbids a class to implement, checked on the
contract and on everything it extends: an interface extending `Throwable`
(`Psr\Http\Client\ClientExceptionInterface`, `Psr\Cache\CacheException`),
`DateTimeInterface`, `UnitEnum`, or `Traversable` without `Iterator` or
`IteratorAggregate` — and an interface declaring a constructor, which a double
never runs. Each is refused with `UnsupportedTarget` naming the ancestor,
rather than dying in the compiler as a fatal error no test can catch. A double
cannot be thrown: construct a real exception and hand it to `throws()`.

A class double is never a partial double. A concrete method of an abstract
class target is dispatched like every other — its body does not run, so a
template method returns the mode's default rather than calling the abstract
step you stubbed. Running real code takes a real instance and
`Understudy::forwarding()`; `Invocation::callOriginal()` needs the same.

### Property hooks (PHP 8.4+)

A contract declaring a property is doublable:

```php
interface Customer
{
    public string $name { get; }
    public Money $balance { get; set; }
}

$customer = Understudy::for(Customer::class);
$customer->name;      // the mode's type-safe default: ''
$customer->balance;   // a depth-1 double of Money, or your defaults() registration
```

No `__get`-based library can do this — `__get` fires only for an
*inaccessible* property, precisely not the case once the contract declares it.
Understudy generates the class source, so it declares the property and puts
the dispatcher inside the hook. Exactly the declared hooks are rendered: a
get-only property refuses a write with PHP's own error. A read answers, in
order, the real instance's value on a forwarding double, whatever the code
under test wrote earlier (a `{ get; set; }` property behaves like a plain
one), and otherwise the same default table a method return goes through —
`Understudy::defaults()` registrations and the depth-1 nested double included.

A property read is **not a call**: it is not recorded, not specifiable with
`when()`/`expect()`, and not judged by strict mode — the same standing a plain
public property already has on a class double. A `clone` of the double does
not carry written property values over: a copy is a double of its own, there
as everywhere. Two shapes are still refused
with the reason: a `readonly` class target whose contract carries an abstract
hook (a readonly class may only be extended by a readonly class, and a hooked
property cannot be readonly), and a by-reference `&get` hook. A concrete hook
on a class target is inherited and keeps running the target's own code.

Parameter defaults are the contract's own, never approximated: the generated
class carries none, and a call that omits an argument receives the default
evaluated from the declaring parameter, in the declaring class — so
`new Stamp(self::LIMIT)`, `[new Stamp(7)]` and a constant holding an object
all work, and an object default is built per call, as PHP builds it. Nothing
is evaluated while the double is generated. Two targets that declare
different defaults for the same parameter are refused; two `self::` defaults
in different classes count as different.

### Doubling a final class

Somebody else's `final` class, no interface, and no way to change it — that is
what `bypassFinals()` is for:

```php
// In your test bootstrap, before the class is autoloaded.
Understudy::bypassFinals(FinalGate::class);   // one class
Understudy::bypassFinals();                    // every class this process loads
```

It is opt-in because the technique has limits that are better met knowingly than
discovered:

| | |
|---|---|
| Order matters | it works only for a class not yet read from disk; a class is read once per process |
| The process is changed | the class really is not final any more, so reflection in your test sees something production does not |
| `final` methods stay | a final method cannot be overridden either way, so a class carrying one is still refused |
| PHAR and preloaded classes | their source arrives as `phar://`, or before any bootstrap ran, so it never passes through the `file://` wrapper |
| The opcode cache is not a way back | however warm the cache is, and whether or not it holds the bypassed file — Linux keeps it out, Windows does not — the class stays open. Not being cached is a cost where it happens, not a guarantee to rely on |
| Another `file://` wrapper | if a user-space wrapper already owns `file://`, understudy refuses rather than replacing it silently, whether or not that wrapper transforms PHP source |

When a class is still final at `for()`, the refusal says which of these it was —
bypass never asked for, asked for other classes but not this one, or asked for
and out of reach — rather than sending you to check the thing that is already
right.

In order of preference: double an interface the class implements; for a value
object, build a real one; introduce an interface. Bypass is the answer when none
of those is available.

### Stubbing

```php
use Rasuvaeff\Understudy\Arg;
use Rasuvaeff\Understudy\Invocation;

use function Rasuvaeff\Understudy\when;

when(fn () => $repository->find(123))->returns($book);
when(fn () => $repository->find(404))->throws(new NotFound());
when(fn () => $repository->find(Arg::any()))->answers(
    fn (Invocation $call) => new Book(title: (string) $call->args[0]),
);

// One value per call, then the last one repeats.
when(fn () => $repository->mode())->returns('fast', 'slow');
```

Two tiers, whichever order they were declared in: a specification that pins
at least one argument to something narrower than "anything" — a literal, any
matcher except `Arg::any()`, or a tail pinned empty by `Arg::none()` — is
tried before one that says nothing about any argument (`Arg::any()` in every
position, an unspelled optional, `Arg::rest()`/`remaining()` standing for
"the rest does not matter"). A catch-all registered *after* a specific stub
therefore steals nothing: the specific one answers its own calls, and the
catch-all takes the rest — the ordering mistake cannot be written. Within a
tier, the layering below stands. Two specifics are never compared against
each other for narrowness; registration order decides between them. An
exhausted call-count expectation keeps answering the matching call, so use a
non-overlapping matcher when a broad fallback should handle later calls.

The closure makes exactly one call on a double, and runs exactly once. Two
calls — nested in the arguments of another, `when(fn () => $repo->find($repo->count()))`,
or side by side — are refused with `InvalidCallSpecification` naming both:
with two, one of them would be specified and the other not. Stub each call
in a `when()` of its own and pass a literal or a matcher where one fed the
other. A recording answers the call with the type's default (`null` for
`?Book`, `0` for `int`) and lets the closure finish, so code after the call
runs against that default; if it does not survive it, the specification
stands. A required parameter has to be spelled; `Arg::rest()` says the ones
after it do not matter, so a wide signature does not need an `Arg::any()` per
position.

`returns()` is checked against the declared return type where it is written:
a value on a `: void` method (`returns(null)` is allowed — it is the idiom for
"answer nothing"), anything on a `: never` method, and a value the type cannot
hold — `null` where the type is not nullable, an array or an object where a
scalar is declared, an object of the wrong class — are refused with the
double's label instead of surfacing later as a `TypeError` naming the generated
class from inside the code under test. The check is no stricter than the
engine: a generated method is not under `strict_types`, so `returns('5')` on
`: int` still answers `5`. Nor is it as strict as the engine: for `int`,
`float`, `bool`, `true` and `false` it only asks for a scalar, so
`returns('abc')` on `: int` or `returns(true)` on `: false` is accepted where it
is written and fails as a `TypeError` from the generated class when the stubbed
call is made — a stub that is never called stays green. What `answers()`
produces can only be judged at the call, and there a wrong type is still PHP's
own `TypeError`.

| Matcher | Matches |
|---|---|
| `Arg::any()` | anything, including `null` |
| `Arg::int(min:, max:)` | an `int` in range — a numeric string does not match |
| `Arg::float(min:, max:)` | a `float` in range — an `int` does not match |
| `Arg::string(matches:)` | a string, optionally against a PCRE pattern |
| `Arg::bool()` | a boolean |
| `Arg::same($v)` | strict identity; for objects, the same instance |
| `Arg::not($v)` | negates a literal or another matcher |
| `Arg::allOf(...)` | everything the operands accept; an operand is a matcher or a literal |
| `Arg::anyOf(...)` | anything at least one operand accepts, so `anyOf('draft', 'review')` reads as a set |
| `Arg::instanceOf($class)` | an instance of the class or interface |
| `Arg::instanceOf($class, fn (Foo $f): bool => …)` | an instance the typed predicate accepts; another type is a mismatch, never a `TypeError` |
| `Arg::equalTo($value)` | equal by structure: same class, equal properties (private ones included), `===` on scalars; cycles are safe |
| `Arg::satisfies($fn)` | whatever the predicate accepts |
| `Arg::containing($entries)` | an array holding these entries and possibly more |
| `Arg::count(minimum:, maximum:)` | an array or `Countable` of that size |
| `Arg::which($method, $value)` | an object whose getter answers this value |
| `Arg::whichProperty($property, $value)` | an object whose public property holds this value |
| `Arg::none()` | an empty variadic tail — last argument only |
| `Arg::remaining()` | the whole variadic tail, any length — last argument only |
| `Arg::rest()` | declared parameters left unspelled — last argument only |

An **optional** parameter needs no matcher at all. The contract says a caller
may leave it out, so a specification that leaves it out says nothing about it
and matches whatever the call passed there:

```php
// claimReady(DateTimeImmutable $t, int $max, array $kinds = [], int $limit = 1000)
verify(fn () => $storage->claimReady(Arg::any(), Arg::any(), Arg::any()), times: 1);
```

matches `claimReady($now, 3, [], 100)`. A failure message renders the
positions the specification never mentioned as `…`, so the report tells the
two apart: `claimReady(any(), any(), any(), …)`.

`Arg::rest()` and `Arg::remaining()` differ in what they stand for:
`remaining()` matches the variadic tail a method declares, while `rest()` says
"the arguments before me matter, the rest of the arity does not" — it is the
one matcher that lets a specification stop before the method's **required**
parameters run out:

```php
when(fn () => $storage->recordOutcome('svc', Arg::rest()))
    ->throws(new RuntimeException('storage unavailable'));
```

A specification that stops before a required parameter *without* ending in
`Arg::rest()` is refused with the reason, rather than becoming a stub that
silently never matches. A
later, narrower specification for the same call still wins over the broad
prefix stub. A static analyser reads the shortened call against the contract's
arity; the [understudy-psalm](https://github.com/rasuvaeff/understudy-psalm)
plugin and the [understudy-phpstan](https://github.com/rasuvaeff/understudy-phpstan)
extension know the idiom and keep that line quiet.

The type matchers are deliberately strict: `Arg::int()` rejects `'5'`, and
`Arg::float()` rejects `1`. A matcher pins the declared type as much as the
value, which is the point in a codebase that runs with `strict_types`.

A matcher that could never match anything is refused where it is written —
with `InvalidSpecificationArgument` — rather than left to fail an expectation
in teardown: `Arg::int(min: 5, max: 1)` and its
`float`/`count` siblings describe an empty range, `Arg::string('/[unclosed')`
is not a pattern PCRE compiles — the latter would also raise a warning inside
the code under test on every call — and `Arg::instanceOf()` needs a class or
interface that is loadable, because a name that is not would simply never
match and say so nowhere.

The pattern is yours and is used as written, PCRE semantics included: `$`
matches before a trailing newline, so `Arg::string('/^ord-\d+$/')` accepts
`"ord-1\n"`. Anchor with `\z` (or add the `D` modifier) where that matters.

A matcher inside a plain array argument is refused for the same reason: an
array is compared by identity, so `find(['id' => Arg::any()])` would match
nothing and say nothing about it. `Arg::containing()` is the matcher that
describes part of an array, and it reads matchers in its own entries —
`Arg::containing(['id' => Arg::int(min: 1)])`, nested as deep as the payload
goes.

`Arg::which()` calls only a public, non-static method that needs no arguments,
and `Arg::whichProperty()` reads only a public, non-static, initialized
property. A getter (or `get` hook) that throws counts as a mismatch, never as an error — matching runs
while the code under test is executing, and a matcher must not be the thing
that breaks it.

A positional matcher sees one argument. A constraint over two or more of them
together — `transfer($from, $to)` where `$from <= $to` must hold, a resize
whose aspect ratio matters — is what `where()` is:

```php
when(fn () => $ledger->transfer(Arg::any(), Arg::any()))
    ->where(fn ($from, $to) => $from <= $to)
    ->returns(true);

verify(
    fn () => $ledger->transfer(Arg::any(), Arg::any()),
    times: 1,
    where: fn ($from, $to) => $from <= $to,
);
```

The closure receives the arguments the call carried, positionally, so it reads
like the method's own signature; it is asked only after every position already
matched, and a call it refuses simply does not match — a broader expectation
can still answer it. `expect()` takes one through the same `->where()`. The
guard runs wherever matching runs, which is inside the code under test: it is
the test's own code, and an exception it raises is the test's own error. One
guard per expectation — a second `where()` is refused with
`InvalidCallSpecification` rather than silently replacing the first. In a
failure message the guard renders as `where(…)`, or as the `description` given:

```php
->where(fn ($w, $h) => $w / $h === 2, description: 'where(16:9)')
```

and when the positions accepted a call but the guard refused it, the report
marks the guard itself — `transfer(any(), any()) *where(…)*` — rather than
blaming a position that did accept.

### Capturing an argument

`Arg::captor()` is the typed replacement for reading `args[N]` out of the call
log — no positional index, no `mixed`, no `instanceof` narrowing ritual:

```php
$options = Arg::captor(DeliveryOptions::class);      // Captor<DeliveryOptions>
when(fn () => $store->temporaryUrl(Arg::any(), Arg::any(), $options->capture()))
    ->returns('https://…');

$subject->run();

$options->last()->downloadName;   // typed: DeliveryOptions
$options->all();                  // list<DeliveryOptions>, in call order
```

`capture()` goes where the argument to observe goes. The typed form matches
like `Arg::instanceOf()`, the bare `Arg::captor()` like `Arg::any()` — and the
value is recorded only once the **whole** specification matched the call, so a
call the other arguments rejected captures nothing. It works in `when()`,
`expect()` and `verify()` alike; a `verify()` captures from the calls it just
claimed, the Mockito reading. A `capture()` inside an `expectSequence()` step
matches but does not record — capture at declaration or at verification, not
in a protocol. A captor inside `Arg::allOf()`, `anyOf()`, `not()` or
`containing()` is refused where it is written: a combinator asks its operands
whether they match, and a captor there would accept the call and record
nothing — correct in every observable way except the one it was written for.
`last()` on a captor that captured nothing
raises `NothingCaptured`; `all()` answers an empty list. Captured values live
exactly as long as the call log: `reset()` and a closing `Understudy::scope()`
drop them, and the captor object is then simply empty again.


### Expecting a call

```php
use function Rasuvaeff\Understudy\expect;

expect(fn () => $repository->save($book));            // exactly once
expect(fn () => $repository->count())->times(3);      // exactly three times
expect(fn () => $repository->count())->times(0);      // not at all
expect(fn () => $repository->count())->times(1, 3);   // a range
expect(fn () => $repository->count())->times(2, null); // at least twice

Understudy::verifyAll();
```

`times()` reads the number of arguments it was **given**, so one argument is an
exact count however it is spelled: `times(minimum: 2)` is `times(2)`, not an
open range. Write the second argument for that.

`expect()` states how often a call must happen and `verifyAll()` checks it. A
`when()` stub is permission rather than a claim — `->times(2)` turns it into
one. `verifyAll(strictStubs: true)` additionally fails a stub that was never
used.

A runner bridge switches that per test class or method with the
`#[StrictStubs]` attribute (`#[StrictStubs(false)]` turns it off). The method
wins over its class, the nearest class over a parent, and either over the
bridge's own default; a bridge asks `StrictStubs::resolve($class, $method,
$default)` and passes the answer to `verifyAll()`.

`verifyAll()` returns how many checks it verified, so a runner adapter counts
real assertions instead of a flat one per test. One check is: an expectation
carrying a claim (`expect()`, or `times()` on a stub); a plain stub under
`strictStubs`, where its use is what is checked; an ordering constraint over
expectations that declared one; an armed protocol, whose completeness is
checked here. A failed check throws rather than returns, so the number only
ever counts checks that passed — and checks `verify()` made earlier are not
part of it: those answered at their own call sites.

```php
$checks = Understudy::verifyAll();   // int: claims + strict stubs + order + protocol
```

An expectation needs no `returns()`: counting and answering are separate
concerns, so the mode's type-safe default supplies the value, and a matched
expectation satisfies a strict double because the call was expected.

A stub and an expectation for the **exact same call** do not stack, and both
orders are refused at registration with `ConflictingExpectation`: whichever
was declared later would take the dispatch, silently discarding the stub's
answer or starving the expectation's count. Say both things about one call in
one registration — `expect(...)->returns(...)`, or `when(...)->times(...)` —
and declare a repeated count once, with `times()`. Overlap is not equality:
a broad fallback stub under a narrower expectation is still the documented
layering.

Two expectations told apart only by `where()` do stack, and each counts the
calls its own guard accepts. The one declared first has to carry the guard; the
newest is asked first, so an unguarded one declared later takes every call and
the earlier is reported as unmet.

Pest has a global `expect()` of its own — import this one as `expect as
expectCall`, or call `Understudy::expect()`.

### Chaining behaviour

```php
when(fn () => $breaker->call($operation))
    ->returns('ok')
    ->then()->throws(new ConnectionLost());
```

One link per call, and the last link keeps answering once the chain runs out.

`throwsWith()` is `throws()` for an exception that has to carry what the call
was made with — `throws()` takes an instance, which cannot know:

```php
when(fn () => $publisher->publish(Arg::any()))
    ->throwsWith(fn (Invocation $call) => new PublishException(
        message: 'Publish failed',
        outboxMessage: $call->arg('message'),
    ));
```

One exception per call, where `throws()` is one instance for all of them. A
throwing `answers()` closure does the same thing and keeps working; this reads
as what it is at the call site.

### Verifying

```php
use function Rasuvaeff\Understudy\verify;

verify(fn () => $repository->save($book));                 // at least once
verify(fn () => $repository->save($book), times: 2);       // exactly twice
verify(fn () => $repository->save($book), minimum: 2);     // no upper bound
verify(fn () => $repository->ping(), never: true);

Understudy::unused($repository);                           // nothing at all
```

Every double records every call, so verification never has to be set up in
advance.

### Has everything been described?

```php
Understudy::nothingElse($repository);   // every call was accounted for
Understudy::nothingElse($repository, $clock, $mailer);   // across several doubles
Understudy::allVerified($repository);   // expectations met AND nothing else
Understudy::verifySequence(             // the exact protocol, across doubles
    fn () => $repository->begin(),
    fn () => $repository->save($book),
    fn () => $repository->commit(),
);
```

A call counts as accounted for when an `expect()` matched it, or a
**successful** `verify()` claimed it. A `when()` stub accounts for nothing —
it is permission, not a description of what happened — and a failed `verify()`
accounts for nothing either. `nothingElse()` takes any number of doubles: one
line closes out the whole test, and a failure names every offender rather
than stopping at the first.

`expect(...)->ordered()` constrains the ordered expectations relative to each
other; unrelated calls may happen in between. When the whole protocol matters,
`verifySequence()` is the tool. It compares the double identity as well as the
method and arguments, even when several doubles implement the same contract.
`allVerified()` checks ordered expectations too.

### Failing at the call that broke the order

Both tools above are retrospective: the exception is raised in teardown, and the
stack trace points at `verifyAll()` rather than at the call that went out of
turn. `expectSequence()` arms the protocol *before* the subject runs, so the
refusal happens inside the offending call and the subject's own frame is on top
of the stack:

```php
Understudy::expectSequence(
    fn () => $repository->begin(),
    fn () => $repository->save($book),
    fn () => $repository->commit(),
);

$service->handle($command);   // fails here, on the call that broke it
```

```text
Understudy `BookRepository` received a protocol call out of turn: step 2 of 3 was expected to be `save(App\Book#1 {title: 'Dune'})`.

The call was:
    commit()

The protocol is:
    1. begin()
    2. save(App\Book#1 {title: 'Dune'})   <- due here
    3. commit()
```

| | |
|---|---|
| **Scope** | the doubles the protocol names. A double it never names is invisible to it |
| **On a named double** | the call is the step due, or something the test configured — anything else is refused |
| **Each step** | due exactly once, in order. `ordered()` is the tool for a relative order that tolerates repeats |
| **Unfinished** | arming is also a claim: `verifyAll()` reports the steps the subject never reached |
| **One at a time** | arming a second protocol while one is still running is refused; a finished one may be replaced |
| **`checkpoint()`** | verifies the protocol with everything else, then drops it — it belongs to the phase that declared it |

The price of the second row is deliberate: a query the subject makes between two
steps — `$repository->find(7)` between `begin` and `save` — has to be stubbed
with `when()`. Without it the protocol cannot tell "not part of this" from "you
got the order wrong", and guessing would put the failure back in teardown, which
is what arming exists to avoid.

A subject with a broad `catch` can swallow the refusal. That is why arming is a
claim as well as a guard: the test still fails, in teardown, with the step it
stopped at.

### Phases, scopes and transcripts

```php
Understudy::checkpoint();                       // verify, then forget what is settled
$result = Understudy::scope(fn () => ...);      // nested context, verified on success
echo Understudy::transcript($repository);       // every call and its outcome
Understudy::idle();                             // true when the test holds no doubles, in any context
```

`transcript()` retains every invocation until `reset()`. `checkpoint()` clears
only the calls it **settled** — the ones a matching `expect()` or a successful
`verify()` claimed — because an unclaimed call is still what `nothingElse()`
reads. A call covered by a `when()` stub alone is never claimed, so it, and the
value it holds, survive every checkpoint of a long test. Use `reset()`,
`scope()` or `lean()` to let go of everything.

Avoid unbounded hot loops through a double when the arguments or results hold
large object graphs; use a real fake for load-sized workloads.

Retention covers **returned values**, and with the runner adapters `reset()`
runs *after* your `#[AfterTest]`/`tearDown()` — so a value a double returned is
still referenced while your teardown runs. For plain data that is only memory;
for a value that owns an OS resource — a stream, a connection, a lock — the
resource is still held. The concrete failure this produces: a forwarding
double returned real file streams, and teardown's directory removal failed
with "Directory not empty" on Windows only, because POSIX unlinks open files
and every Linux run stayed green. Two remedies:

```php
Understudy::lean($double);                       // keep calls, not returned values
$result = Understudy::scope(fn () => ...);       // or drop the whole context early
```

`lean()` keeps the invocation — method, arguments, sequence — so matching,
`verify()`, `transcript()` and `nothingElse()` work unchanged, but the
returned value is not retained: `Invocation::returned()` raises
`OutcomeUnavailable`, the way it already does for a call that threw, and the
transcript shows `returned (value not kept: lean)`. It is one-way for the
double's lifetime, and it also caps the per-call memory growth of a hot loop.
The one thing `lean()` cannot release is the stable slot behind a
by-reference (`&`) return — callers hold a live reference into it, and the
language requires the storage to outlive the call.
A double whose returned values own OS resources should be built lean, or built
and used inside `Understudy::scope()`, which drops the context — outcomes
included — before the lifecycle teardown runs.

`scope()` returns whatever its callback returns, and drops the nested context
either way — a failure inside is never replaced by a teardown error. On
success it verifies the context it opened, and only that one: the enclosing
context is still running, and a claim the test has not got round to satisfying
is none of a nested scope's business. The test as a whole is answered for by
`verifyAll()`, `checkpoint()` and the runner adapter's teardown. A double
created in a scope is invalid after that scope closes. Configuration and
verification must run in the context that owns the double; normal calls may be
made from another Fiber and are still recorded in the owner's log.
`checkpoint()` keeps the understudies, their modes and their labels while
clearing what the current phase has settled.

### Reading the call log

```php
use Rasuvaeff\Understudy\Arg;

$calls = Understudy::calls(fn () => $repository->find(Arg::any()));

$calls[0]->args;          // [123]
$calls[0]->arg('id');     // 123 — by the contract's own parameter name
$calls[0]->didReturn();   // true
$calls[0]->returned();    // the value it answered with
$calls[1]->thrown();      // the throwable, if it threw
```

`null` is a valid return value, which is why the outcome is asked about
(`didReturn()`) rather than inferred from the value. `arg()` takes a position
or the contract's parameter name and refuses a name the method does not
declare, rather than answering `null` — which is a value an argument can
legitimately have. An argument the caller omitted reads as the contract's
default, exactly as it does in `args`.

```php
$last = Understudy::lastCall(fn () => $repository->find(Arg::any()));

$last?->args;   // the newest matching call, null when there was none
```

`lastCall()` is the null-safe replacement for `count($calls) - 1`: an empty
log has no last element, and static analysis cannot prove otherwise, so the
index arithmetic reports `int<-1, max>` before the test even runs.

### Retiring a replaced double

```php
Understudy::forget($replaced);
```

For the double a test built and then replaced — `$this->generator =
$this->fixedGenerator('other')` leaves the first one behind, still holding its
stubs. Under `verifyAll(strictStubs: true)` that stub is a failure about a
double the test no longer uses; `forget()` retires it, so verification,
accounting and reset stop seeing it. Calling anything on the object afterwards
— or asking about its calls — fails with `ForgottenDouble`, which names
`forget()` rather than sending you looking for a `reset()` you never wrote.
One-way, like every other form of forgetting here.

### Modes

| Mode | Unmatched call answers with |
|---|---|
| Loose (default) | a type-safe default: `null`, `0`, `''`, `[]`, an empty generator … |
| Strict (`Understudy::strict($double)`) | an immediate failure naming the method, the call, and what did not accept it |

| Forwarding (`Understudy::forwarding($double, $real)`) | whatever the real instance answers, recorded like any other call |

`Understudy::strict()` and `Understudy::label()` answer with the double they
configured, so the mode can be chosen where the double is handed over:

```php
$definitions = [
    ClientInterface::class => Understudy::strict(Understudy::for(ClientInterface::class)),
];
```

A loose double never invents a value by running someone else's constructor, and
never hands back an unconstructed instance of a real class. What it can hand
back is another understudy: a return type that can itself be doubled becomes
one, one level deep, which the same test can configure. That double is a
generated stand-in, not the target with its constructor skipped — and a fresh
one on every call: `$outer->inner() === $outer->inner()` is false. A test that
takes one and verifies against it sees only the calls made on that instance;
stub the method with `returns()` when the collaborator has to be stable.

A built-in interface is the exception: a method declared `: Stringable`,
`: Countable`, `: JsonSerializable`, `: ArrayAccess` or `: IteratorAggregate`
answers `NoDefaultValue` and names the way out, even though `Understudy::for()`
doubles all five. Such a return type almost always means a concrete
implementation, and standing a stub in for it would answer a question the test
did not ask. An interface of your own that extends one of them does get a
nested double.

One level, and no further — a double created this way refuses to produce
another, so `$a->b()->c()` says so rather than inventing a third collaborator
the test never asked for. Registering a factory for `C` is how you say you meant
it. Where no safe value exists it says so, and names the way out.

A method declared `: static` is the exception that needs no invention: the
receiver IS the double, so it answers with itself and a fluent contract chains
without a stub for each link. `: self` is a different claim — it names the
contract, not the receiver — and answers with a nested double like any other
class-typed return.

### Saying what a default should be

A nested double of `LoggerInterface` answers everything with a default and tells
the test nothing. A `NullLogger` is usually what it wanted:

```php
Understudy::defaults(LoggerInterface::class, fn () => new NullLogger());
Understudy::defaults(ClockInterface::class, fn () => FakeClock::frozen());
```

A registration outranks `null` on a nullable return: a method declared
`?ClockInterface` answers with the registered clock, because saying what the
type should be means it there too. Without a registration such a method is
still `null`.

The nearest registration wins, measured as distance in the type graph: an exact
match first, then the closest registered ancestor. Two ancestors the same
distance away raise `AmbiguousDefaultFactory` rather than letting whichever was
registered first decide — a tie has no order a reader could predict. A factory
that produces the wrong type raises `InvalidDefaultValue`.

Registrations belong to the current context: sibling Fibers do not see each
other's, and `Understudy::reset()` drops them with the test. Register them in a
per-test fixture rather than once for a whole suite.

### Wiring a subject

```php
['sut' => $service, 'doubles' => $d] = Understudy::wire(CatalogService::class);

/** @var Repository $repository */
$repository = $d['repository'];
when(fn () => $repository->find(1))->returns($book);

Assert::same($service->lookup(1), $book);
```

`wire()` reads the constructor and nothing else: no container, no property
injection, no setters. A unit test cares about the collaborators the class
itself asks for.

| Constructor parameter | What it gets |
|---|---|
| a class or interface | a double, returned in `doubles` under the parameter name |
| a nullable object | a double — `null` is something the test can ask for explicitly |
| an intersection | one double of both contracts |
| a union of several object types | refused: picking one would be a guess |
| an object that cannot be doubled, with a default | its own default, applied by PHP |
| a scalar with a default | the declared default, and no double |
| a scalar without one | refused, naming the override to pass |
| a variadic tail | left empty; inventing entries would invent collaborators |
| a by-reference parameter | refused — overrides are values, and passing one would promise a reference semantics `wire()` does not have |

`overrides: ['name' => $value]` replaces one dependency with a real instance or a
double you built yourself; those are yours already, so they do not appear in
`doubles`. Every refusal happens before the constructor runs, so a wrong type is
reported by `wire()` rather than as a `TypeError` from inside the subject.

A variadic tail takes a list, and every element is checked against the declared
type before the constructor runs:

```php
['sut' => $service] = Understudy::wire(TaggedService::class, ['tags' => ['a', 'b']]);
```

Anything that is not a list — a bare value, a string-keyed array — is refused by
name, as is an element of the wrong type. Filling a tail this way means the
parameters before it are passed positionally, so an omitted optional one has its
declared default materialized; that is the one place `wire()` evaluates a
default rather than letting PHP apply it.

### Forwarding to a real object

```php
$real = $container->get(CacheInterface::class);
$spy = Understudy::for(CacheInterface::class);
Understudy::forwarding($spy, $real);

when(fn () => $spy->get('key'))->throws(new PoolOverload());
```

Everything the test did not configure runs for real and is recorded; `get('key')`
throws. The target has to satisfy every contract the double stands in for, or it
is refused.

`Understudy::delegate()` is that pair in one expression: it builds the double,
turns forwarding on and hands the double back —

```php
$spy = Understudy::delegate(CacheInterface::class, $real);
```

`Understudy::for($real)` is the shorthand for a non-final class: it builds a
double of that object's class and remembers the object, but keeps answering with
defaults until `Understudy::forwarding($double)` turns delegation on. Wrapping
something is not the same as delegating to it. A final class is refused — its
class is already loaded, so the double cannot keep the concrete type you are
holding.

Inside an answer, one call can go through on its own:

```php
when(fn () => $spy->get('key'))
    ->answers(fn (Invocation $call) => strtoupper((string) $call->callOriginal()));
```

Eight things are worth knowing before relying on it:

- **A class double runs the real bodies on itself.** The state the real
  instance held is copied onto the double when `forwarding()` is called, and an
  unmatched call executes the parent implementation with `$this` still the
  double — so a self-call inside the real code re-enters the double: it meets
  stubs, an armed protocol and the call log, and every call is recorded, the
  boundary one and the self-calls alike. Two consequences to hold on to:
  `static::class` inside a real body names the generated class rather than
  yours, and a `final` or `private` method is not overridden, so a self-call to
  one of those runs the real body directly — it works, but nothing intercepts
  or records it. The instance itself stops receiving the calls: after
  `forwarding()` it holds the state it had at that moment, and assertions
  belong on the double. The copy is shallow, which is the reach the instance
  already had — an object-valued property is the same object on both sides, so
  writes *through* one still land on the donor's collaborators.
- **An interface double proxies instead.** It has no bodies to reach: the call
  runs on the real instance, only the call at the boundary is recorded, and
  self-calls happen inside the real object where nothing can see them.
- **Running inline needs the instance to be exactly the doubled class.** A
  donor that is a *subclass* carries overrides the doubled class's own bodies
  do not contain, and running those bodies in their place would change which
  code executes — such a double keeps the proxy form, where the overrides answer.
  An inline double also cannot be re-pointed at a second instance: its state
  was copied from the first, a `readonly` property cannot be written twice, and
  a second copy would discard everything the real code has written since. Build
  a second double for the other instance.
- **A `: never` method reaches the real implementation.** Its throw lives
  there, and a forwarding double has something that can answer for itself.
- **An understudy is not a valid target.** Forwarding to one — itself included
  — sends every call back into a dispatcher, and an unmatched one keeps coming
  back until the stack runs out.
- **A by-reference argument is the caller's variable.** A forwarded method
  writes to it, and the call log keeps both readings — what was passed and what
  it became — so a verification still sees the value the caller handed over.
- **A by-reference return is the real method's reference.** Writing through what
  a forwarded `&items()` returned changes the real object's state. A configured
  answer gets storage of its own and leaves that state alone.
- **A fluent method comes back as the double.** When the real code returns
  `$this`, that already *is* the double — the parent body ran on it — so a
  chain stays doubled by itself. A `clone $this` works too: the copy is
  adopted while the body runs and inherits this double's forwarding, so a
  wither comes back as a working double — carrying none of this one's stubs,
  the same rule a `clone $double` in the test follows. Adoption asks for a
  copy of *this* double, holding its state: a body that clones another double
  it was handed gets a fresh double of the right class instead, and so does a
  `clone $double` written in your own `answers()` closure, even when a real
  body is what reached it. Two doubles of one class in the same state cannot
  be told apart — `__clone()` is given no reference to what it copied — so a
  copy of one of those is adopted and answers for real; it does so over the
  state it already holds, which is the other double's. What is refused, with
  `OriginalReturnTypeViolation`, is a real body handing out a `new static`:
  that object is of the generated class, so the return type accepts it, but no
  context knows it and every call on it would fail as an unregistered
  double — under the proxy the same shape was refused as a foreign instance.
- **`callOriginal()` follows the double's own form.** On an inline double it
  runs the parent body on the double, over the state the double holds — the
  donor's copy stopped being the current one at the first inline call. On every
  other double it runs on the real instance, where self-calls stay inside it.

### Failure messages

```text
Understudy `BookRepository` expected `tag('alpha', 2)` to be called exactly 1 time,
but it was never called.

The following calls to `tag` were made during this test:
    tag(*'beta'*, 2)
```

The asterisks mark the argument that differed — borrowed from
[NSubstitute](https://nsubstitute.github.io). `Understudy::label($double, '…')`
names a double when several of the same contract are in play; without a label
the second and later doubles of one contract are numbered — `BookRepository`,
`BookRepository#2` — so a report still says which one.

An object argument is matched by identity, so two instances never match however
equally they read — and the message has to be able to show which of the two
reasons it was:

```text
Understudy `BookRepository` expected `save(App\Book#1 {title: 'Dune'})` to be called
exactly 2 times, but it was called 1 time.

The following calls to `save` were made during this test:
    save(App\Book#1 {title: 'Dune'})
    save(*App\Book#2 {title: 'Dune'}*)
```

`#1` and `#2` are aliases numbered within one message, in order of first
appearance: the same instance keeps one number wherever it appears, so the log
line above says "this is the object you named" and the marked one says "this is
a rebuilt copy". They are not object ids — an id is reused after a collection,
and the same failing test would print different numbers on different runs.

The braces list **public** properties, up to five, at the same depth budget the
rest of the message uses. Nothing is called to render them: an object that keeps
its state behind getters renders as its alias alone, because running a getter to
print a message would run the code under test at the worst possible moment.

A strict double refuses at the call rather than in teardown, and says what it
compared the call against:

```text
Understudy `BookRepository` is strict and received an unexpected call to `tag()`.

The call was:
    tag('beta', 1)

Nothing configured for `tag` accepted it:
    tag(*string(matches: /^a/)*, *2*)

Configure it first: when(fn () => $double->tag(...))->returns(...)
```

The marks are read from the expectation's side: each one is an argument that
rejected this call, including a position the call never carried. Everything
configured for that method is listed — the dispatcher's own order, up to five,
then a count — because a stub that could never have matched is often exactly the
one the test meant to write. When nothing at all is configured for the method,
there is nothing to compare against and the message stays the single line naming
it.

A message is written for a reader, and its wording is not part of the package's
public contract: a patch release may reword one. Anything that acts on a
failure rather than printing it — a runner adapter, an IDE plugin, a report
aggregator — reads `VerificationFailed::failures()` instead: the readonly
fields of `VerificationFailure` and every existing `FailureKind` case are
stable, and a **new** kind may arrive in a minor release, so match on the enum
with a `default` arm rather than exhaustively. A test asserting on the exact
text of a message is asserting on prose.

### Cleaning up

```php
Understudy::reset();
Understudy::idle();   // true when the test holds no doubles, in any context
```

The [understudy-testo](https://github.com/rasuvaeff/understudy-testo) and
[understudy-phpunit](https://github.com/rasuvaeff/understudy-phpunit) adapters
verify and reset for you after every test; without one, call `reset()` in your
own teardown. Isolation and accounting are different things: each Fiber gets
its own recording phase, call log and sequence counter, but `verifyAll()`,
`reset()`, `idle()` and `checkpoint()` cover every context the test put
understudies in. A body that runs in a Fiber is still the test's, and an
adapter asks about the test from wherever it stands.

### Using Pest

Pest already owns the global `expect()` function, so importing understudy's
setup verb collides with it. Import the function under another name:

```php
use function Rasuvaeff\Understudy\expect as expectCall;

expectCall(fn () => $books->find(7));
```

or use the collision-free static form everywhere:

```php
Understudy::expect(fn () => $books->find(7));
```

`when()` and `verify()` are globally free and need no alias.

## Security

Understudy generates a class per set of contracts and evaluates it once per
process. It never loads code from user input and writes no files. It reads the
filesystem only when a test opts into `bypassFinals()`, which replaces the
`file://` wrapper and rewrites class sources in memory as PHP loads them. It
holds all state in `WeakMap`s keyed by the double object — never by
`spl_object_id()`, which PHP reuses after collection.

**Arguments are printed verbatim in failure messages and in `transcript()`,
with one exception.** A parameter the contract marks `#[\SensitiveParameter]`
is rendered as its type and nothing else — `login('user', string
SensitiveParameter)` — the way PHP redacts such a parameter in its own stack
traces. Everything else goes into the message as written, and a failure message
is read from a CI log: mark the parameter, or keep the secret out of the
argument. The literals your own specification passes are not redacted; they are
in your test file already.

It is a development dependency. Do not install it in production.

## Compatibility policy

The public contract is every class, interface, enum, exception, and free
function marked `@api`. Types marked `@internal` are implementation details and
may change in any release. The `1.x` line keeps the names, signatures, and
readonly fields of the public API stable; constructors only gain optional
parameters at the end. Removing, renaming, or narrowing an existing public
member is a major-version change.

A return type may be **widened** in a minor release where no caller can
observe the change: `verifyAll()` went from `void` to `int` in a minor,
because a method that answered nothing cannot have had a caller reading the
answer, and `Understudy` is `final`, so no override shadows it. The same
reasoning admits a parameter widened to a supertype every existing argument
already satisfies. Narrowing is never minor.

`VerificationFailure` fields and existing `FailureKind` cases are stable. A
minor release may add a new failure kind or populate a new field, so code that
matches `FailureKind` must include a default branch. Failure messages are prose
and may be reworded in a minor release; consumers should use
`VerificationFailed::failures()` for structured handling.

The family releases in this order: `rasuvaeff/understudy` first, then
`understudy-testo`, `understudy-psalm`, `understudy-phpunit`, and
`understudy-phpstan`. Each satellite's 1.x line requires the core with a caret
on the current major (`^1.0`). Supporting a newer PHP minor widens the PHP
constraint in a patch release; dropping a supported PHP version is a major
release.

## Examples

Runnable scripts live in [examples/](examples/) — one per concept: the three
modes, `wire()`, ordering and protocol verification, the defaults registry, and
reading a failure as data. Each checks itself and exits non-zero on a mismatch,
so `bin/package-audit` runs them as a gate rather than linting them.

## The understudy family

| Package | What it is |
|---|---|
| **rasuvaeff/understudy** *(this package)* | The engine: doubles, matchers, expectations, verification. |
| [rasuvaeff/understudy-testo](https://github.com/rasuvaeff/understudy-testo) | Testo adapter — verification and reset around every test. |
| [rasuvaeff/understudy-phpunit](https://github.com/rasuvaeff/understudy-phpunit) | PHPUnit and Pest adapter — the same, through a trait. |
| [rasuvaeff/understudy-psalm](https://github.com/rasuvaeff/understudy-psalm) | Psalm plugin — matcher-aware specifications and misuse diagnostics. |
| [rasuvaeff/understudy-phpstan](https://github.com/rasuvaeff/understudy-phpstan) | PHPStan extension — the same for PHPStan, plus its own rules. |

## Development

```bash
make build          # validate, normalize, require-checker, cs, psalm, unit, integration, examples
make cs-fix
make psalm
make test
make mutation       # infection, release gate at 92% MSI
make release-check

make perf-install   # once: the comparative benchmark harness in perf/
make perf           # against Mockery, Prophecy and PHPUnit
make perf-cold      # cold start, one process per double
make perf-memory    # bytes retained per live double
```

Infection's Covered Code gate stands at 92% MSI. A single local run above that
value does not change the gate because mutant counts vary across environments.

Or through Docker directly:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
```

`spikes/` holds the feasibility fixtures the design rests on; `bash
spikes/run.sh` runs them under any PHP 8.3+ binary.

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
