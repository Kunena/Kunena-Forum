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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Mark as solved" is shown to the author when the task lets him do it: in a locked category, and to a banned author, the button only
 * gave an error. (The page needs a whole site: its code is read.)
 */
final class TopicSolvedButtonTest extends UnitTestCase
{
    public function testTheButtonHasTheRulesOfTheTask(): void
    {
        foreach (['src/site/src/Controller/Topic/Item/Actions/TopicItemActionsDisplay.php', 'src/site/src/Controllers/Topic/TopicModerationTrait.php'] as $file) {
            $this->assertSame(1, preg_match('/\$owner += (.*?first_post_userid.*?);/s', Files::read($file), $rule), $file);

            foreach (['/topic->locked/', '/category(\(\))?->locked/i', '/->isBanned\(\)/'] as $part) {
                $this->assertMatchesRegularExpression($part, $rule[1], $file);
            }
        }
    }
}
