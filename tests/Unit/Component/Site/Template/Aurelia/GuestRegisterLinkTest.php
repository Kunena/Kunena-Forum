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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The form of a new topic or reply offers a guest to register only when the site takes new users, with the address of the login
 * integration (KunenaLogin, as below the messages): the link was a fixed one of Joomla, also with the registration turned off.
 * (The layout needs a whole site: its code is read.)
 */
final class GuestRegisterLinkTest extends UnitTestCase
{
    public function testTheLinkIsTheOneOfTheLoginIntegration(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/edit/default.php');

        $this->assertStringNotContainsString('option=com_users&view=registration', $source);
        $this->assertStringContainsString('$registerUrl = KunenaLogin::getInstance()->getRegistrationURL();', $source);
        $this->assertMatchesRegularExpression('/\$register\s+= \$registerUrl \? /', $source);
    }
}
