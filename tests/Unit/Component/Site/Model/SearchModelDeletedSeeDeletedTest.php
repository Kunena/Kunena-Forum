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

namespace Kunena\Tests\Unit\Component\Site\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The search of the deleted posts ("Trashed") has the rule "Show deleted messages" (modSeeDeleted): it took the categories where the
 * user may restore a topic, which is every moderator of the category, and a moderator who may not see the deleted posts read their
 * whole text in the results (the topic refuses them to him). The lists of the deleted topics and messages filter so already.
 * (The search needs the database of a site: its code is read.)
 */
final class SearchModelDeletedSeeDeletedTest extends UnitTestCase
{
    public function testTheDeletedSearchHasTheRuleOfTheDeletedPosts(): void
    {
        $model  = Files::read('src/site/src/Model/SearchModel.php');
        $helper = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Forum/Message/KunenaMessageHelper.php'));

        $this->assertStringContainsString("'seeDeleted'  => true,", $model);
        $this->assertStringContainsString("if (\$mode === 'deleted' && !empty(\$params['seeDeleted'])) {\n            \$catlist = KunenaAccess::getInstance()->filterSeeDeleted(\$catlist, KunenaUserHelper::getMyself());", $helper);

        // Before the list of the allowed categories is made.
        $this->assertLessThan(strpos($helper, '$allowed = implode('), strpos($helper, 'filterSeeDeleted($catlist'));
    }

    /**
     * The module of the latest posts shows the deleted ones through this model: to a moderator who does not see them in the topic, too.
     */
    public function testTheListOfTheLatestPostsAsksForIt(): void
    {
        $model = Files::read('src/site/src/Model/TopicsModel.php');

        $this->assertMatchesRegularExpression('/\[\'seeDeleted\'\] += true;\s+\[\$this->total, \$this->messages\] = KunenaMessageHelper::getLatestMessages\(/', $model);
    }
}
