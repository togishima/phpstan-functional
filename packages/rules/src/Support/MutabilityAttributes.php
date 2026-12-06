<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PHPStan\Reflection\AttributeReflection;
use PHPStan\Type\Type;
use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

/**
 * Shared reading of #[Mutable] / #[Mutates] from PHPStan's @api attribute reflection.
 *
 * Attribute names are resolved to FQCN by PHPStan, so `use ... as Alias` and FQCN
 * usages compare equal while a foreign `Other\Mutable` does not.
 *
 * The reason contract is decided on the argument type PHPStan resolves for the
 * attribute: it must be exactly one constant string that is not blank (whitespace,
 * incl. Unicode spaces, only). PHP only allows constant expressions in attribute
 * arguments, so besides literals this accepts class constants (`self::REASON`),
 * global constants and literal concatenation when PHPStan resolves them to one known
 * string. Anything it cannot resolve that way (undefined constant, non-string value,
 * or a class that is not autoloadable for PHPStan) is Unresolved and reported, never
 * silently accepted.
 */
final class MutabilityAttributes
{
    public const string MUTABLE = Mutable::class;
    public const string MUTATES = Mutates::class;

    /**
     * @param list<AttributeReflection> $attributes
     * @return list<AttributeReflection>
     */
    public static function filter(array $attributes, string $attributeClass): array
    {
        return array_values(array_filter(
            $attributes,
            static fn (AttributeReflection $attribute): bool => strcasecmp($attribute->getName(), $attributeClass) === 0,
        ));
    }

    /**
     * @param list<AttributeReflection> $attributes
     */
    public static function has(array $attributes, string $attributeClass): bool
    {
        return self::filter($attributes, $attributeClass) !== [];
    }

    /**
     * True when at least one #[Mutates] with a valid reason is present.
     *
     * @param list<AttributeReflection> $attributes
     */
    public static function hasValid(array $attributes, string $attributeClass): bool
    {
        foreach (self::filter($attributes, $attributeClass) as $attribute) {
            if (self::reasonStatus($attribute) === ReasonStatus::Valid) {
                return true;
            }
        }

        return false;
    }

    public static function reasonStatus(AttributeReflection $attribute): ReasonStatus
    {
        $arguments = $attribute->getArgumentTypes();

        return self::reasonStatusOfType($arguments['reason'] ?? null);
    }

    /**
     * @param Type|null $type the resolved type of the `reason` argument, null when it is absent
     */
    public static function reasonStatusOfType(?Type $type): ReasonStatus
    {
        if ($type === null) {
            return ReasonStatus::Missing;
        }

        $strings = $type->getConstantStrings();
        if (count($strings) !== 1 || !$type->isString()->yes()) {
            return ReasonStatus::Unresolved;
        }

        return preg_match('/^[\s\p{Z}]*$/u', $strings[0]->getValue()) === 1
            ? ReasonStatus::Blank
            : ReasonStatus::Valid;
    }

    public static function shortName(string $attributeClass): string
    {
        return substr($attributeClass, (int) strrpos($attributeClass, '\\') + 1);
    }
}
