<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node\Expr;

/**
 * A storage location written by a statement, normalized to its root `$this->property`.
 */
final readonly class WriteTarget
{
    /**
     * @param string|null $propertyName null when the property name cannot be resolved (`$this->{$name}`)
     * @param Expr $expr the root `$this->...` fetch, used for line numbers
     */
    public function __construct(
        public ?string $propertyName,
        public Expr $expr,
    ) {}

    public function describe(): string
    {
        return $this->propertyName === null ? '$this->{...}' : '$this->' . $this->propertyName;
    }
}
