<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Codegen;

use Rasuvaeff\Understudy\Matcher\ArgumentMatcher;

/**
 * Renders Reflection types back into source.
 *
 * Parameters are widened with `ArgumentMatcher` by {@see TargetUnifier}, which
 * appends that branch exactly once after collecting the types of every target.
 * Widening is legal because PHP parameters are contravariant: an override may
 * accept more than the contract declares. It is what lets `Arg::any()` be
 * passed where the contract says `int`, while every other wrong type is still
 * rejected by PHP itself before the call reaches the dispatcher.
 *
 * @internal
 */
final class TypeRenderer
{
    public const string MATCHER = '\\' . ArgumentMatcher::class;

    private function __construct() {}

    /**
     * The contract's own parameter type, with `?T` expanded to `T|null` and
     * intersections parenthesised so a matcher branch can be appended in DNF.
     *
     * @param \ReflectionClass<object>|null $declaringClass
     *
     * @return string empty when the contract declares no type, since there is
     *                then nothing to union a matcher onto
     */
    public static function parameterType(?\ReflectionType $type, ?\ReflectionClass $declaringClass = null): string
    {
        if (!$type instanceof \ReflectionType) {
            return '';
        }

        return self::resolveSelf(
            self::resolveParent(self::renderParameter($type), $declaringClass),
            $declaringClass,
        );
    }

    /**
     * @return non-empty-string
     */
    private static function renderParameter(\ReflectionType $type): string
    {

        if ($type instanceof \ReflectionIntersectionType) {
            return '(' . self::render($type) . ')';
        }

        if ($type instanceof \ReflectionNamedType && $type->allowsNull() && $type->getName() !== 'null') {
            $name = $type->getName();

            // `?Book` has to expand to `\Book|null`, keeping the leading
            // backslash: the generated class lives in its own namespace, and a
            // relative name would resolve to a class that does not exist.
            return $name === 'mixed' ? 'mixed' : self::qualify($type) . '|null';
        }

        return self::render($type);
    }

    /**
     * `mixed` and `object` already admit any matcher instance, so widening
     * them would only produce a redundant — and for `mixed`, illegal — union.
     */
    public static function acceptsMatcher(?\ReflectionType $type): bool
    {
        if (!$type instanceof \ReflectionNamedType) {
            return false;
        }

        return in_array($type->getName(), ['mixed', 'object'], strict: true);
    }

    /**
     * @param \ReflectionClass<object>|null $declaringClass
     *
     * @return non-empty-string
     */
    public static function returnType(?\ReflectionType $type, ?\ReflectionClass $declaringClass = null): string
    {
        return $type instanceof \ReflectionType
            ? self::resolveSelf(self::resolveParent(self::render($type), $declaringClass), $declaringClass)
            : 'mixed';
    }

    /**
     * Replaces the `parent` keyword with the class it names.
     *
     * It has to go: inside the generated class `parent` means the TARGET, not
     * the target's parent, so writing it through declares something the
     * contract never promised — narrower than promised for a return, and
     * illegally narrow for a parameter, which PHP rejects outright.
     *
     * PHP 8.5 resolves this in Reflection and hands over a class name; 8.3
     * and 8.4 hand over the literal keyword. It therefore only ever reaches
     * here on the older two, which is exactly why it went unnoticed — the
     * newest engine papers over it.
     *
     * Done on the rendered string because the keyword can sit inside a union
     * or an intersection, and there is no honest way to build a
     * `ReflectionType` of one's own to hand back instead.
     *
     * @param non-empty-string $rendered
     * @param \ReflectionClass<object>|null $declaringClass
     *
     * @return non-empty-string
     */
    private static function resolveParent(string $rendered, ?\ReflectionClass $declaringClass): string
    {
        if (!str_contains(strtolower($rendered), 'parent')) {
            return $rendered;
        }

        $parent = $declaringClass?->getParentClass();

        if ($parent === false || !$parent instanceof \ReflectionClass) {
            return $rendered;
        }

        // Word boundaries, and not already qualified: a class genuinely named
        // `Parent`, or `\App\Parent`, is somebody's own name and not the
        // keyword.
        $replacement = '\\\\' . $parent->getName();
        $resolved = preg_replace(
            '/(?<![\\\\\\w])parent(?![\\\\\\w])/i',
            $replacement,
            $rendered,
        );

        return $resolved === null || $resolved === '' ? $rendered : $resolved;
    }

    /**
     * Replaces the `self` keyword with the class it names.
     *
     * Inside the generated class `self` is the generated class — a subclass of
     * the target — so a parameter written through would accept less than the
     * contract does, and PHP rejects the override as narrowed. For a return the
     * keyword would be legal, and it would still be wrong: the default for
     * `: self` is a double of the contract it names, and a bare `self` names
     * no class to double.
     *
     * PHP 8.5 resolves `self` in Reflection for a class or an interface; 8.3
     * and 8.4 do not, and no version does for a method that came from a trait.
     * The declaring class Reflection reports for a trait method is the class
     * using the trait, which is what `self` means there.
     *
     * @param non-empty-string $rendered
     * @param \ReflectionClass<object>|null $declaringClass
     *
     * @return non-empty-string
     */
    private static function resolveSelf(string $rendered, ?\ReflectionClass $declaringClass): string
    {
        if (!$declaringClass instanceof \ReflectionClass) {
            return $rendered;
        }

        $resolved = preg_replace(
            '/(?<![\\\\\\w])self(?![\\\\\\w])/i',
            '\\\\' . $declaringClass->getName(),
            $rendered,
        );

        return $resolved === null || $resolved === '' ? $rendered : $resolved;
    }

    /**
     * @return non-empty-string
     */
    private static function render(\ReflectionType $type): string
    {
        if ($type instanceof \ReflectionUnionType) {
            return implode('|', array_map(
                static fn(\ReflectionType $part): string => $part instanceof \ReflectionIntersectionType
                    ? '(' . self::render($part) . ')'
                    : self::render($part),
                $type->getTypes(),
            ));
        }

        if ($type instanceof \ReflectionIntersectionType) {
            return implode('&', array_map(self::render(...), $type->getTypes()));
        }

        \assert($type instanceof \ReflectionNamedType);

        $name = $type->getName();
        $nullable = $type->allowsNull() && $name !== 'null' && $name !== 'mixed' ? '?' : '';

        return $nullable . self::qualify($type);
    }

    /**
     * A class name written into generated source must be absolute; a builtin
     * or a relative keyword must not be.
     *
     * @return non-empty-string
     */
    private static function qualify(\ReflectionNamedType $type): string
    {
        $name = $type->getName();

        return $type->isBuiltin() || in_array(strtolower($name), ['self', 'static', 'parent'], strict: true)
            ? $name
            : '\\' . $name;
    }
}
