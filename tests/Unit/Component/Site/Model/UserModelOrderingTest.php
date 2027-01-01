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
 * The list of the users is ordered by a column which it shows. "filter_order=username" ordered it by the usernames (the names to
 * log in) when the forum shows the real names, and "filter_order=email" by the e-mail addresses which the members hide: the
 * order gave them away. (The state of the model needs a whole site: its code is read.)
 */
final class UserModelOrderingTest extends UnitTestCase
{
    public function testOnlyTheShownNameAndForAModeratorTheEmailOrderTheList(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Model/UserModel.php'));

        // The name only by a column which has it (KunenaUserName::sortColumn(): not the display names, not a choice of each user).
        $this->assertStringContainsString("\$fields = array_filter(['id', KunenaUserName::sortColumn()]);", $source);

        // The other columns only when the list shows them (as the sorts of Agora): the order by the hidden last visit gave away who
        // came last.
        $this->assertStringContainsString(
            "foreach (['registerDate' => 'userlistJoinDate', 'lastvisitDate' => 'userlistLastVisitDate', 'posts' => 'userlistPosts', 'karma' => 'userlistKarma', 'uhits' => 'userlistUserHits'] as \$field => \$option) {\n            // The karma only when the forum has it: with the karma turned off the list still ordered by the old values.\n            if (\$this->config->{\$option} && (\$field !== 'karma' || \$this->config->showKarma)) {\n                \$fields[] = \$field;",
            $source,
        );
        $this->assertStringContainsString('if ($this->config->userlistEmail && $this->me->isModerator()) {', $source);
        $this->assertStringNotContainsString("\$fields = ['id', 'username', 'name',", $source);
    }
}
