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
 * With "Hide Super Users in user list" the users to mention of a new topic (the autocomplete of @) leave the Super Users out, as
 * the search of the mentions does: their name, id and avatar were given to any member who typed the first letters. (The task
 * needs a whole site: its code is read.)
 */
final class MentionSuperUsersHiddenTest extends UnitTestCase
{
    public function testTheSuperUsersAreLeftOut(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertSame(1, preg_match('/\n    protected function searchUsersToMention\(.*?\n    \}\n/s', $source, $m));
        $this->assertStringContainsString(
            "if (\$this->config->superAdminUserlist) {\n            \$query->where(\$db->quoteName('a.id') . ' NOT IN (SELECT '",
            $m[0],
        );
    }
}
