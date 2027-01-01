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

namespace Kunena\Tests\Unit\Component\Administrator\View;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tab of the IP addresses of a user in the backend lists the other users of an address once escaped: each name was escaped, and
 * the joined list was escaped again (an imported username with "&" was "&amp;amp;").
 */
final class UserEditIpUsersTest extends UnitTestCase
{
    public function testTheListIsEscapedOnce(): void
    {
        $layout = Files::read('src/admin/tmpl/user/edit.php');

        $this->assertStringContainsString("\$userlist[] = \$this->escape(\$curuser->username) . ' (' . \$this->escape(\$curuser->mescnt) . ')';", $layout);
        $this->assertStringContainsString("Text::sprintf('COM_KUNENA_USERIDUSED', \$userlist)", $layout);
        $this->assertStringNotContainsString("Text::sprintf('COM_KUNENA_USERIDUSED', \$this->escape(\$userlist))", $layout);
    }
}
