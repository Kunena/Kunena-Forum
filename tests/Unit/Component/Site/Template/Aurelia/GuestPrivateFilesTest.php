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
 * A guest has no button to make a file of his post private: the server refuses it for guests, so the button did nothing and the file
 * stayed for everybody. (The form needs a whole site: its code is read.)
 */
final class GuestPrivateFilesTest extends UnitTestCase
{
    public function testTheButtonsArePartOfTheFormOfAMember(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/edit/default.php');

        $this->assertStringContainsString('$privateFiles = $this->config->privateMessage && $this->me->exists();', $source);
        $this->assertStringContainsString("addScriptOptions('com_kunena.privateMessage', \$privateFiles)", $source);
        $this->assertMatchesRegularExpression('/if \(\$privateFiles\) : \?>\s*<button id="set-secure-all"/', $source);
    }
}
