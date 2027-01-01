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
 * The tool "Permissions" shows the name of the user once escaped: the view took getName(), which escapes it, and the layout escaped
 * it again ("Tom & Jerry" was "Tom &amp; Jerry"). (The tool needs a whole site: its code is read.)
 */
final class ToolsPermissionsNameTest extends UnitTestCase
{
    public function testTheNameIsText(): void
    {
        $view   = Files::read('src/admin/src/View/Tools/HtmlView.php');
        $layout = Files::read('src/admin/tmpl/tools/permissions.php');

        $this->assertStringContainsString("\$data['userName']   = \$userid ? \$user->getName('', false) : Text::_('COM_KUNENA_TOOLS_PERMS_GUEST');", $view);
        $this->assertStringContainsString("\$this->escape(\$data['userName'])", $layout);
    }
}
