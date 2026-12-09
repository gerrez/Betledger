<?php

namespace Tests\Unit\Domain;

use App\Domain\LikePattern;
use PHPUnit\Framework\TestCase;

class LikePatternTest extends TestCase
{
    public function test_it_wraps_the_lower_cased_term_in_wildcards(): void
    {
        $this->assertSame('%man utd%', LikePattern::contains('Man UTD'));
    }

    public function test_wildcards_and_the_escape_character_match_themselves(): void
    {
        $this->assertSame('%100!%!_!!%', LikePattern::contains('100%_!'));
    }
}
