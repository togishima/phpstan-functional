<?php

declare(strict_types=1);

namespace App\Domain\InvalidMutable;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutable as Writable;
use PhpstanFunctional\Attribute\Mutates;

const GLOBAL_REASON = 'A namespaced global constant';

final class Valid
{
    public const string REASON = 'Constant expressions resolving to one non-blank string are accepted';

    #[Mutable(reason: 'Named literal')]
    private int $named = 0;

    #[Writable('Positional literal through an alias')]
    private int $aliased = 0;

    #[\PhpstanFunctional\Attribute\Mutable(reason: 'Fully qualified')]
    private int $fullyQualified = 0;

    #[Mutable(reason: 'Constant ' . 'concatenation of literals')]
    private int $concatenated = 0;

    #[Mutable(reason: self::REASON)]
    private int $classConstant = 0;

    #[Mutable(reason: GLOBAL_REASON)]
    private int $globalConstant = 0;

    #[Mutable(reason: 'Static properties are mutableStaticState\'s job')]
    private static int $static = 0;

    public function __construct(
        #[Mutable(reason: 'Promoted constructor parameter')]
        private int $promoted = 0,
    ) {}

    #[Mutates(reason: 'Literal')]
    public function change(): void {}

    #[Mutates(reason: self::REASON)]
    public function classConstant(): void {}

    #[\Other\Mutable]
    public function foreignAttributeIsNotOurs(): void {}
}

final class Invalid
{
    public const string EMPTY_REASON = '';

    #[Mutable]
    private int $missing = 0; // E missing reason

    #[Mutable(reason: '')]
    private int $empty = 0; // E empty

    #[Mutable(reason: " \t\n ")]
    private int $whitespace = 0; // E whitespace only

    #[Mutable(reason: UNDEFINED_REASON_CONSTANT)]
    private int $undefinedConstant = 0; // E cannot be resolved

    #[Mutable(reason: 42)]
    private int $notAString = 0; // E not a string

    #[Mutable(reason: 'First'), Mutable(reason: 'Second')]
    private int $duplicate = 0; // E duplicate

    #[Mutable(reason: 'Contradiction')]
    private readonly int $readonly; // E readonly

    #[Mutates(reason: 'Wrong target')]
    private int $mutatesOnProperty = 0; // E Mutates on a property

    #[Mutable(reason: 'Still checked')]
    #[Mutates]
    private int $both = 0; // E Mutates on a property (its own reason is not checked there)

    public function __construct(
        #[Mutable(reason: 'Contradiction')] // E promoted readonly
        private readonly int $promotedReadonly = 0,
        #[Mutable] // E promoted, missing reason
        private int $promotedMissing = 0,
    ) {
        $this->readonly = 1;
    }

    #[Mutable(reason: 'Wrong target')] // E Mutable on a method
    public function mutableOnMethod(): void {}

    #[Mutates] // E missing reason
    public function mutatesWithoutReason(): void {}

    #[Mutates(reason: '   ')] // E blank
    public function mutatesBlank(): void {}

    #[Mutates(reason: self::EMPTY_REASON)] // E constant resolving to ''
    public function mutatesEmptyConstant(): void {}

    #[Mutates(reason: 'First')] // E duplicate
    #[Mutates(reason: 'Second')]
    public function mutatesTwice(): void {}

    public function parameters(
        #[Mutable(reason: 'Valid on a parameter since v0.2 (design 6.2)')] int $mutableParameter,
        #[Mutates(reason: 'Never valid on a parameter')] int $mutatesParameter, // E
        #[Mutable] int $missingReason, // E
        #[Mutable(reason: '   ')] int $blankReason, // E
        #[Mutable(reason: UNDEFINED_REASON_CONSTANT)] int $unresolvedReason, // E
        #[Mutable(reason: 'First')] #[Mutable(reason: 'Second')] int $twice, // E
        #[Mutable(reason: GLOBAL_REASON)] int $constantReason,
    ): void {
        $closure = function (#[Mutable] int $inClosure): void {}; // E
        $arrow = fn (#[Mutates(reason: 'No')] int $inArrow): int => $inArrow; // E
    }
}

function withParameter(#[Mutable(reason: 'Command updates its argument')] \stdClass $ok, #[Mutable] \stdClass $bad): void {} // E

final readonly class ReadonlyClass
{
    public function __construct(
        #[Mutable(reason: 'Contradicts the readonly class')] // E
        public int $value,
    ) {}
}
