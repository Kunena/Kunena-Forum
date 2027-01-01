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

namespace Kunena\Tests\Unit\Component\Site\Controller\Category;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The subscribed categories in the tab of a profile link their pages to the list of the subscriptions of that user: the links had
 * the address of the profile, which builds the tab again from its first page, so a user with more than ten categories never saw
 * the others. They have the length of the pages of the tab: the list took its own, so page 2 began at its first category. (The tab needs a whole site, and the test site has fewer categories than a page: the code is read.)
 */
final class CategorySubscriptionsTabPagesTest extends UnitTestCase
{
    public function testThePagesOfTheTabAreTheOnesOfTheList(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Category/Subscriptions/CategorySubscriptionsDisplay.php'));

        $pagination = strpos($source, '$this->pagination = new KunenaPagination($total, $limitstart, $limit);');
        $uri        = strpos($source, "\$this->pagination->setUri(new Uri('index.php?option=com_kunena&view=category&layout=user&userid=' . (int) \$this->user->userid . '&limit=' . \$limit));");

        $this->assertNotFalse($pagination);
        $this->assertNotFalse($uri, 'The pages link to the list of the user.');
        $this->assertLessThan($uri, $pagination);
        $this->assertStringContainsString("if (\$this->getOptions()->get('embedded', false)) {", $source);
    }
}
