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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The links behind a list keep what the list shows (the lists need a whole site: their code is read; list-filters-pages.cy.js opens the
 * lists which a guest sees).
 */
class ListPageLinksTest extends UnitTestCase
{
    /**
     * "More" under the topics of a profile (all of them) opened the list with the default time, the last month.
     */
    public function testMoreOfAProfileHasTheTimeOfTheList(): void
    {
        $source = Files::read('src/site/src/Controller/Topic/Listing/User/TopicListingUserDisplay.php');

        $this->assertSame(1, preg_match('/\$this->moreUri = new Uri\((.*?)\n\s*\);/s', $source, $address));
        $this->assertStringContainsString("'&sel=' . \$this->state->get('list.time')", $address[1]);
    }

    /**
     * The name in the filter of the moderation log (ci-admin, j.doe) was not in the links to the other pages.
     */
    public function testTheLogKeepsTheNameOfItsFilter(): void
    {
        $this->assertStringContainsString(
            "->setAdditionalUrlParam('fuser', \$this->logFilters['user'])",
            Files::read('src/site/src/Controller/Topic/Modlog/TopicModlogDisplay.php'),
        );
    }
}
