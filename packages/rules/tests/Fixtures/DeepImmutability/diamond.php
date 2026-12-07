<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\Diamond;

// Generated diamond DAG: Level0 -> 4x Level1 -> ... -> Level11 -> DateTimeImmutable.
// Without memoization the walk would visit 4^12 paths.

final readonly class Level0
{
    public function __construct(public Level1 $a, public Level1 $b, public Level1 $c, public Level1 $d) {}
}

final readonly class Level1
{
    public function __construct(public Level2 $a, public Level2 $b, public Level2 $c, public Level2 $d) {}
}

final readonly class Level2
{
    public function __construct(public Level3 $a, public Level3 $b, public Level3 $c, public Level3 $d) {}
}

final readonly class Level3
{
    public function __construct(public Level4 $a, public Level4 $b, public Level4 $c, public Level4 $d) {}
}

final readonly class Level4
{
    public function __construct(public Level5 $a, public Level5 $b, public Level5 $c, public Level5 $d) {}
}

final readonly class Level5
{
    public function __construct(public Level6 $a, public Level6 $b, public Level6 $c, public Level6 $d) {}
}

final readonly class Level6
{
    public function __construct(public Level7 $a, public Level7 $b, public Level7 $c, public Level7 $d) {}
}

final readonly class Level7
{
    public function __construct(public Level8 $a, public Level8 $b, public Level8 $c, public Level8 $d) {}
}

final readonly class Level8
{
    public function __construct(public Level9 $a, public Level9 $b, public Level9 $c, public Level9 $d) {}
}

final readonly class Level9
{
    public function __construct(public Level10 $a, public Level10 $b, public Level10 $c, public Level10 $d) {}
}

final readonly class Level10
{
    public function __construct(public Level11 $a, public Level11 $b, public Level11 $c, public Level11 $d) {}
}

final readonly class Level11
{
    public function __construct(public \DateTimeImmutable $at) {}
}

/** Same diamond with a mutable leaf: reported once per claim, with one path. */
final readonly class DirtyLeaf
{
    public function __construct(public \DateTime $at) {} // E
}

final readonly class DirtyLevel0
{
    public function __construct(public DirtyLevel1 $a, public DirtyLevel1 $b, public DirtyLevel1 $c, public DirtyLevel1 $d) {} // Ex4
}

final readonly class DirtyLevel1
{
    public function __construct(public DirtyLevel2 $a, public DirtyLevel2 $b, public DirtyLevel2 $c, public DirtyLevel2 $d) {} // Ex4
}

final readonly class DirtyLevel2
{
    public function __construct(public DirtyLevel3 $a, public DirtyLevel3 $b, public DirtyLevel3 $c, public DirtyLevel3 $d) {} // Ex4
}

final readonly class DirtyLevel3
{
    public function __construct(public DirtyLeaf $a, public DirtyLeaf $b, public DirtyLeaf $c, public DirtyLeaf $d) {} // Ex4
}
