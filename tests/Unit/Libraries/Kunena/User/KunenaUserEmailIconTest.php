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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The icon of the e-mail address of a profile has the address escaped in its href, as in its title: Joomla's rule of the e-mail
 * keeps quotes out of the accounts it saves, but an address of an integration or of an import is not checked, and a quote ended the
 * attribute. (The icon needs the template of a site: its code is read.)
 */
final class KunenaUserEmailIconTest extends UnitTestCase
{
    public function testTheAddressIsEscapedInTheLink(): void
    {
        $source = Files::read('src/libraries/kunena/src/User/KunenaUser.php');

        $this->assertStringContainsString("'<a href=\"mailto:' . \$this->escape(\$this->email) . '\"", $source);
        $this->assertStringNotContainsString("'<a href=\"mailto:' . \$this->email . '\"", $source);
    }
}
