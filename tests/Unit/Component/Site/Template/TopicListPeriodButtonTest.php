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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The list "Topics need attention" of the moderators has no period to choose (its controller sets no state): the button "Apply" of the period
 * stood there alone and only loaded the page again. (The layout needs a whole site: its code is read.)
 */
final class TopicListPeriodButtonTest extends UnitTestCase
{
    public static function templates(): array
    {
        return ['aurelia' => ['aurelia'], 'agora' => ['agora']];
    }

    #[DataProvider('templates')]
    public function testTheButtonIsThereOnlyWithThePeriod(string $template): void
    {
        $code   = str_replace("\r\n", "\n", Files::read('src/site/template/' . $template . '/layouts/topic/list/default.php'));
        $before = substr($code, 0, (int) strpos($code, 'displayTimeFilter('));

        $this->assertStringStartsWith("<?php if (\$view != 'user' && isset(\$this->state)) : ?>", substr($before, (int) strrpos($before, '<?php if (')));
    }

    /**
     * "Unsubscribe selected" on the list of a member (More, in his profile): without his id the moderator lost his own subscriptions, and the member kept his.
     */
    #[DataProvider('templates')]
    public function testTheSubscriptionsOfAMemberAreSentWithHisId(string $template): void
    {
        $code      = Files::read('src/site/template/' . $template . '/layouts/topic/list/default.php');
        $before    = substr($code, 0, (int) strpos($code, 'name="userid"'));
        $condition = substr($before, (int) strrpos($before, '<?php if ('));

        $this->assertStringContainsString("\$view == 'user' ||", $condition);
        $this->assertStringContainsString("'subscriptions'", $condition);

        // The favorites are changed for the user himself only.
        $this->assertStringContainsString('=== (int) $this->me->userid ? [\'unfavorite\'] : []', Files::read('src/site/src/Controller/Topic/Listing/User/TopicListingUserDisplay.php'));
    }
}
