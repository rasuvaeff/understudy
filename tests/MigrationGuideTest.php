<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Tests;

use Rasuvaeff\Understudy\Arg;
use Rasuvaeff\Understudy\Captor;
use Rasuvaeff\Understudy\ExpectBuilder;
use Rasuvaeff\Understudy\Invocation;
use Rasuvaeff\Understudy\Understudy;
use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Data\DataProvider;
use Testo\Lifecycle\AfterTest;
use Testo\Test;

/**
 * Runs what the migration guides say. A fence titled after the library the
 * reader comes from (` ```php [Mockery]`) quotes that library and is left
 * alone; every other PHP block is executed over the fixtures of
 * {@see self::PRELUDE}, and its comments are promises: `// SomeException` at
 * the end of a line says the block throws it there, `// true` or `// 50.0`
 * after a call says what the call gives.
 */
#[Test]
#[CoversNothing]
final class MigrationGuideTest
{
    private const string GUIDES = __DIR__ . '/../docs/src/guide/migrating-from-';

    private const string PRELUDE = <<<'PHP'
        namespace Rasuvaeff\Understudy\Tests\Guide%s;

        use Rasuvaeff\Understudy\Arg;
        use Rasuvaeff\Understudy\Invocation;
        use Rasuvaeff\Understudy\Understudy;
        use Testo\Assert;
        use function Rasuvaeff\Understudy\{expect, verify, when};

        final readonly class Book { public function __construct(public string $title = '') {} }
        interface BookRepository {
            public function find(int $id): ?Book;
            public function save(Book $book): void;
            public function contains(Book $book): bool;
        }
        class Checkout {
            public function __construct(private ?object $deps = null) {}
            public function rate(): float { return 0.1; }
            protected function discount(): float { return 1.0; }
            public function total(float $sum): float { return $sum * $this->discount(); }
        }

        $repo = Understudy::for(BookRepository::class);
        $deps = new \stdClass();
        [$book, $a, $b, $expected] = [new Book('book'), new Book('a'), new Book('b'), new Book('expected')];

        PHP;

    #[AfterTest]
    public function tearDown(): void
    {
        Understudy::reset();
    }

    #[DataProvider('blockProvider')]
    public function anExampleDoesWhatItSays(string $code, ?string $exception): void
    {
        $file = tempnam(sys_get_temp_dir(), 'guide');
        file_put_contents($file, '<?php ' . sprintf(self::PRELUDE, substr(hash('sha256', $code), 0, 12)) . self::withPromises($code));
        $thrown = null;

        try {
            (static function (string $file): void {
                require $file;
            })($file);
        } catch (\Throwable $error) {
            $thrown = $error;
        } finally {
            unlink($file);
        }

        if ($thrown instanceof \Throwable && $exception === null) {
            throw $thrown;
        }

        Assert::same($thrown instanceof \Throwable ? (new \ReflectionClass($thrown))->getShortName() : null, $exception);
    }

    public static function blockProvider(): iterable
    {
        foreach (['mockery', 'phpunit'] as $guide) {
            preg_match_all('~^```php[ ]*\n(.*?)^```$~ms', self::guide($guide), $blocks);
            self::assertFound($guide, count($blocks[1]));

            foreach ($blocks[1] as $index => $code) {
                $throws = preg_match('~//\s*(\w+)$~m', $code, $match) === 1 && class_exists('Rasuvaeff\Understudy\Exception\\' . $match[1]);

                yield sprintf('%s #%d', $guide, $index + 1) => [$code, $throws ? $match[1] : null];
            }
        }
    }

    #[DataProvider('mappingProvider')]
    public function aMappingNamesWhatExists(string $class, string $method): void
    {
        Assert::true(method_exists($class, $method), sprintf('%s::%s() is in the guide but not in the code', $class, $method));
    }

    public static function mappingProvider(): iterable
    {
        $owners = ['Arg' => Arg::class, 'Understudy' => Understudy::class, '$captor' => Captor::class];

        foreach (['mockery', 'phpunit'] as $guide) {
            preg_match_all('~^\|(?:[^|]|\\\\\|)+\|((?:[^|]|\\\\\|)+)\|~m', self::guide($guide), $rows);
            $translations = implode("\n", $rows[1]);
            preg_match_all('~(Arg|Understudy|\$captor)(?:::|->)(\w+)\(~', $translations, $calls, PREG_SET_ORDER);
            preg_match_all('~(?:[`)…])->(\w+)\(~u', $translations, $chained);

            self::assertFound($guide, count($calls));
            self::assertFound($guide, count($chained[1]));

            foreach ($calls as [, $owner, $method]) {
                yield $guide . ': ' . $owner . ' ' . $method => [$owners[$owner], $method];
            }

            foreach ($chained[1] as $method) {
                yield $guide . ': ' . $method => [ExpectBuilder::class, $method];
            }
        }

        yield 'the answer closure' => [Invocation::class, 'arg'];
    }

    /** `$call;   // 50.0: why` becomes an assertion on the call. */
    private static function withPromises(string $code): string
    {
        return (string) preg_replace('~^(\$\w+->.+);\s*// (true|false|null|[\d.]+)\b.*$~m', 'Assert::same($1, $2);', $code);
    }

    /** A renamed fence or a reshaped table must not turn the check into nothing. */
    private static function assertFound(string $guide, int $count): void
    {
        if ($count === 0) {
            throw new \LogicException(sprintf('Nothing to check was found in the %s guide', $guide));
        }
    }

    private static function guide(string $name): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(self::GUIDES . $name . '.md'));
    }
}
