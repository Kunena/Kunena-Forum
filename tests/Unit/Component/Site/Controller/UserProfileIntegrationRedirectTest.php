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
 * With a profile integration (Community Builder, JomSocial, EasySocial) the profile of the forum goes to the profile of the same
 * member in that component: the profile of member 42 went to the profile of the visitor (a guest to the page of the guests).
 * (The redirect needs a whole site with the integration: its code is read.)
 */
final class UserProfileIntegrationRedirectTest extends UnitTestCase
{
    public function testTheRedirectGoesToTheProfileOfTheAddress(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertSame(1, preg_match('/public function display\(.*?\n    \}\n/s', $source, $method));
        $this->assertStringNotContainsString('$url = $this->me->getUrl(false);', $method[0]);
        $this->assertStringContainsString("\$userid = \$this->app->getInput()->getInt('userid');", $method[0]);
        $this->assertStringContainsString('$url    = ($userid ? KunenaUserHelper::get($userid) : $this->me)->getUrl(false);', $method[0]);
    }
}
