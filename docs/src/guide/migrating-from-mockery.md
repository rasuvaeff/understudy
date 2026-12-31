---
title: Migrating from Mockery
description: "The verb-by-verb mapping, the traps that survive a mechanical translation, and what deliberately does not carry over."
---

# Migrating from Mockery

No aliases and no converter. The table maps the verb you know to the shape
here, and the sections after it cover what a mechanical translation gets wrong.

::: tip Also rendered outside the site
This guide and [Migrating from PHPUnit](/guide/migrating-from-phpunit) are the
same document as `MIGRATION.md` in the repository, so a reader who never opens
the site still gets them.
:::

## The mapping

| Mockery | Understudy | Notes |
|---|---|---|
| `Mockery::mock(BookRepository::class)` | `Understudy::for(BookRepository::class)` | |
| `Mockery::mock(BookRepository::class, ['count' => 3])` | `Understudy::for(BookRepository::class)` and one `when()` per entry | |
| `Mockery::spy(BookRepository::class)` | `Understudy::for(BookRepository::class)` | every double records its calls |
| `$mock->shouldReceive('find')` | `when(fn () => $mock->find(...))` | a real call; no method-name string |
| `->once()` / `->twice()` / `->times(3)` | `expect(fn () => …)->times(3)` | an `expect()` is checked by `verifyAll()` or the adapter |
| `->never()` | `expect(…)->times(0)` | |
| `->atLeast()->once()` | `expect(…)->times(1, null)` | |
| `->andReturn($book)` | `->returns($book)` | |
| `->andReturnUsing(fn …)` | `->answers(fn (Invocation $i) => …)` | arguments come from `$i->args` |
| `->andReturnSelf()` | `->returns($mock)` | the double itself |
| `->andReturnTrue()` / `->andReturnNull()` | `->returns(true)` / `->returns(null)` | |
| `->andReturnArg(0)` | `->answers(fn (Invocation $i) => $i->args[0])` | |
| `->andThrow(new NotFound())` | `->throws(new NotFound())` | |
| `->andReturn($a, $b)` | `->returns($a, $b)` | one per call, last repeats |
| `->with(123, Mockery::any())` | inside the closure: `find(123, Arg::any())` | |
| `Mockery::on(fn ($x) => …)` | `Arg::satisfies(fn ($x) => …)` | |
| `->withArgs(fn ($from, $to) => …)` | `->where(fn ($from, $to) => …)` | a joint constraint over the whole argument list |
| `Mockery::type(Foo::class)` | `Arg::instanceOf(Foo::class)` | |
| `->withAnyArgs()`, or no `with()` at all | inside the closure: `method(Arg::rest())` | also the escape from spelling a wide signature: `method('svc', Arg::rest())` |
| `Mockery::capture($x)` | `Arg::captor(X::class)` + `$captor->capture()` | `last()` / `all()` are typed through the class-string — no `instanceof` at the read site |
| `$mock->shouldNotHaveReceived('save')` | `Understudy::unused($mock)` | or `verify(…, never: true)` for one call |
| `$mock->shouldHaveReceived('save')` | `verify(fn () => $mock->save(…))` | after the fact |
| `->shouldHaveReceived('save')->once()->withArgs(fn …)` | `verify(fn () => $mock->save(Arg::rest()), times: 1, where: fn …)` | |
| `->ordered()` | `expect(…)->ordered()` | or `verifySequence()` / `expectSequence()` for a whole protocol |
| `->makePartial()` / `Mockery::spy($real)` | `Understudy::delegate(Contract::class, $real)` + stubs on top | a stub wins, everything else runs for real — and is recorded. Pass the **class** to get what `makePartial()` does with a self-call: the bodies run on the double, so `$this->other()` meets your stub. An interface there proxies instead |
| `Mockery::mock(Token::class, [$options])->makePartial()` | `Understudy::delegate(Token::class, new Token($options))` | the constructor runs once, on the real object |
| `Mockery::close()` | the adapter's `reset()`, or your own teardown | |

## The traps

These survive a mechanical translation and change what the test asserts.

### `shouldReceive()->once()` used as setup

```php [Mockery]
// often written just to make the call answer something
$mock->shouldReceive('find')->once()->andReturn($book);
```

If all you needed was a value, the translation is `when(…)->returns($book)`,
not `expect(…)`. A `when()` is **permission**; an `expect()` is a claim. Moving
incidental setup across as an expectation turns arrangement into an assertion,
and the test starts failing for reasons it never meant to check.

Translate to `expect()` only where the count was the point.

### A spy that counted every call

```php [Mockery]
$spy->shouldHaveReceived('save')->times(2);
```

`expect()` counts only the calls matching **its** arguments. Without
`nothingElse()`, a second call with different arguments passes:

```php
expect(fn () => $repo->save($expected))->times(2);
Understudy::nothingElse($repo);        // ← do not lose this
```

A hand-rolled counter caught the stray call; the migration must not lose it.
The [cookbook case](/cookbook/spy-counter) has the runnable version.

### `Mockery::close()` was global; contexts are not

Mockery's container is global to the process, and `close()` tears it down.
Understudy holds one [context per fiber](/guide/lifecycle/fibers), and a
[runner adapter](/adapters/testo) resets it after every test.

If you are porting a suite that called `Mockery::close()` in `tearDown()`,
install the adapter and delete the call rather than replacing it with
`Understudy::reset()` — the adapter's reset runs in `finally`, so it also
covers the tests that failed.

### A suite that never closed the container

`->once()` is only a claim if something calls `Mockery::close()`: a
`tearDown()`, or the `MockeryPHPUnitIntegration` trait. A suite with neither
passes whatever the counts are. With the adapter installed every `expect()` is
checked, so such a suite can go red on its first run here. Read those failures
one by one: each is either a defect the counts were meant to catch or a count
that was never true.

### `with()` compares loosely

Mockery matches scalars and arrays with `==`, and a string that names a class
matches any instance of it. Here an argument matches by `===`:

```php
when(fn () => $repo->find(7))->returns($book);          // 7, never '7' or 7.0
when(fn () => $repo->save(Arg::instanceOf(Book::class)))->returns(null);   // was: ->with(Book::class)
```

An object has to be the same instance in both libraries. For one that is equal
but built elsewhere, say `Arg::equalTo($book)`.

### A stub and an expectation for the same call

Mockery lets you keep adding to one `shouldReceive` chain. Understudy refuses a
second registration naming the exact same call:

```php
when(fn () => $repo->find(7))->returns($book);
expect(fn () => $repo->find(7));       // ConflictingExpectation
```

Say both things in one registration: `expect(…)->returns(…)`, or
`when(…)->times(…)`. See
[Getting started](/guide/intro/getting-started#two-rules-that-catch-everyone-once).

## What does not carry over

### `alias:` and `overload:`

```php [Mockery]
Mockery::mock('alias:App\Registry');
Mockery::mock('overload:App\Mailer');
```

Understudy does not patch statics or replace classes at load time. There is no
equivalent, deliberately — the technique changes the process for everything
that runs after it.

The replacement is an interface plus [`wire()`](/guide/wiring): give the
collaborator a contract, take it through the constructor, and double it.
Where the class is final and not yours to change,
[`bypassFinals()`](/guide/doubles/final-classes) is the narrow escape, and it
covers a class — not a static call.

### `shouldAllowMockingProtectedMethods()`

A specification is a real call, and PHP does not let a test call a protected
method. Widen it in a subclass that exists for the test, then delegate to that:

```php
class OpenCheckout extends Checkout
{
    public function discount(): float
    {
        return parent::discount();
    }
}

$checkout = Understudy::delegate(OpenCheckout::class, new OpenCheckout());
when(fn () => $checkout->discount())->returns(0.5);

$checkout->total(100.0);   // 50.0: the real total() met the stub
```

The same subclass is the way to call a protected method that a Mockery partial
used to expose.

### Partials of an abstract class

`makePartial()` on an abstract class gives an object without a real one behind
it. `delegate()` needs a real object, so the test declares the smallest concrete
subclass and delegates to an instance of that.

### Method-name strings anywhere

There is no `shouldReceive('find')` form to fall back to. That is the whole
point of the library, and it is why a rename now breaks compilation rather than
matching.

### Localised failure messages

Understudy's messages are English only. They are also
[structured data](/guide/failure-messages#reading-a-failure-as-data) if you are
building a reporter.

## Teardown semantics side by side

| | Mockery | Understudy |
|---|---|---|
| State lives in | a process-global container | one context per fiber |
| Torn down by | `Mockery::close()` | the adapter, in `finally` |
| After a failing test | `close()` still verifies | nothing is verified — the original failure wins |
| Between fibers | shared | isolated |

The third row is worth a second read. Understudy never verifies after a failing
body, so the adapter cannot mask the error that actually happened.
