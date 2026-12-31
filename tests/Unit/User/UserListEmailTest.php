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

namespace Kunena\Tests\Unit\User;

use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\TestCase;

/**
 * The column with the e-mail addresses of the user list follows the choice of the member, as the profile does: it showed every address.
 */
class UserListEmailTest extends TestCase
{
    public function testTheListAsksWhetherTheAddressMayBeSeen(): void
    {
        $layout = Files::read('src/site/template/aurelia/layouts/user/list/default.php');

        $this->assertSame(1, substr_count($layout, "HTMLHelper::_('email.cloak', \$user->email)"));
        $this->assertStringContainsString("\$user->email && \$this->me->canDisplayEmail(\$user) ? HTMLHelper::_('email.cloak', \$user->email)", $layout);
    }
}
