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

namespace Kunena\Tests\Unit\Plugin\Quickicon\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The group of the quick icon without a stored value is the default of the manifest, the icons of the update checks
 * ("update_quickicon", as the update icon of Joomla): the code fell back to "mod_quickicon", so after an upgrade from empty
 * parameters (or a discover install) the icon moved to the other group of icons. (The icon needs a whole backend: its code is read.)
 */
final class QuickiconDefaultContextTest extends UnitTestCase
{
    public function testTheDefaultGroupIsTheOneOfTheManifest(): void
    {
        $this->assertMatchesRegularExpression('/name="context"\s+type="text"\s+default="update_quickicon"/', Files::read('src/plugins/plg_quickicon_kunena/kunena.xml'));
        $this->assertStringContainsString("\$this->params->get('context', 'update_quickicon')", Files::read('src/plugins/plg_quickicon_kunena/src/Extension/Kunena.php'));
    }
}
