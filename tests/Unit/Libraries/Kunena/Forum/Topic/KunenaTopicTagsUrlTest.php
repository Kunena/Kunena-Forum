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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The link of a tag lists all the topics of the tag (sel=-1). Without a time the list took the default time of the lists (the
 * setting "list time", 720 hours), which it applies before the tag: a topic of the tag whose last post was two months ago was not in
 * the list of its tag, for every guest and every member with the default time. (The address goes through the router of a site: its
 * code is read.)
 */
final class KunenaTopicTagsUrlTest extends UnitTestCase
{
    public function testTheLinkOfATagHasAllTheTimes(): void
    {
        $source = Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopicTags.php');

        $this->assertStringContainsString("'index.php?option=com_kunena&view=topics&layout=default&ftag=' . \$tagId . '&sel=-1'", $source);
    }

    /**
     * A multilingual site: the badge of a tag in another language gave the topics without the tag too, its filter was dropped.
     */
    public function testATagOfAnotherLanguageFilters(): void
    {
        $this->assertStringContainsString('if (!$everyLanguage && KunenaMultilanguage::isEnabled())', Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopicTags.php'));
        $this->assertStringContainsString('!isset(KunenaTopicTags::getAvailable(true)[$tag])', Files::read('src/site/src/Controller/Topic/Listing/ListDisplay.php'));
    }
}
