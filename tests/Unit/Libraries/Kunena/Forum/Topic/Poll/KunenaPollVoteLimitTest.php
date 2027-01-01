<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic\Poll;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPoll;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * "Maximum Number of Votes Per User" limits the votes of a user when "Single Vote Only" is off (a changed vote counts too). It was
 * checked only with "Single Vote Only" on, where a second vote is refused before, so the setting did nothing.
 */
final class KunenaPollVoteLimitTest extends UnitTestCase
{
    public static function limits(): array
    {
        return [
            'no vote yet'                                => [0, false, 3, false],
            'votes left'                                 => [2, false, 3, false],
            'all the votes used'                         => [3, false, 3, true],
            'more votes than the limit (lowered since)'  => [5, false, 3, true],
            'a limit of one: the vote cannot be changed' => [1, false, 1, true],
            'no limit set'                               => [50, false, 0, false],
            'single vote only: its own rule'             => [1, true, 3, false],
        ];
    }

    #[DataProvider('limits')]
    public function testIsOutOfVotes(int $votes, bool $voteOne, int $max, bool $expected): void
    {
        $this->requireJoomla();

        $this->assertSame($expected, KunenaPoll::isOutOfVotes($votes, $voteOne, $max));
    }

    /**
     * The rule of the vote asks for the limit, and no longer only when "Single Vote Only" is on; the check which added the time of the
     * last vote (a date) as a number to the setting is gone.
     */
    public function testTheVoteRuleChecksTheLimit(): void
    {
        $this->requireJoomla();

        $method = new ReflectionMethod(KunenaTopic::class, 'authoriseVote');
        $lines  = file($method->getFileName());
        $code   = implode('', \array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertStringContainsString('KunenaPoll::isOutOfVotes(', $code);
        $this->assertStringNotContainsString('$config->pollNbVotesByUser && $config->pollAllowVoteOne', $code);
        $this->assertStringNotContainsString('(int) $poll->getMyTime($user) +', $code);
    }

    /**
     * A changed vote adds one to the votes of the user (the votes were set back to 1, so the limit was never reached).
     */
    public function testAChangedVoteIsCounted(): void
    {
        $this->requireJoomla();

        $method = new ReflectionMethod(KunenaPoll::class, 'storeVote');
        $lines  = file($method->getFileName());
        $code   = implode('', \array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertStringNotContainsString("quoteName('votes') . ' = 1'", $code);
        $this->assertSame(2, substr_count($code, "quoteName('votes') . ' = ' . (\$myvotes + 1)"));
    }
}
