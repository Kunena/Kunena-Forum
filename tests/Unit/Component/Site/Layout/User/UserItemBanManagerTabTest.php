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

namespace Kunena\Tests\Unit\Component\Site\Layout\User;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tab "List of banned users" of the profile of a moderator has its own parameters: it took the ones of the tab before it, so
 * its page size was the one of that tab (30 after the attachments, 10 after the unapproved posts). (The tabs need a whole site:
 * their code is read.)
 */
final class UserItemBanManagerTabTest extends UnitTestCase
{
    public function testTheTabHasItsOwnParameters(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Layout/User/UserItem.php'));

        $this->assertSame(1, preg_match('/if \(\$showListofBanGiven\) \{(.*?)\$tabs\[\'banmanager\'\] = \$tab;/s', $source, $m));

        $own     = strpos($m[1], "\$params = [");
        $request = strpos($m[1], "tabRequest('User/Ban/Manager', new Input(\$params), \$params)");

        $this->assertNotFalse($own, 'The tab sets its parameters.');
        $this->assertNotFalse($request);
        $this->assertLessThan($request, $own);
        $this->assertStringContainsString("'limit'      => 10", $m[1]);
    }
}
