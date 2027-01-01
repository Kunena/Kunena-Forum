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
use PlgQuickiconKunenaInstallerScript;

/**
 * The quick icon is switched on when it is installed, not at an update of the forum: an administrator may have switched it off.
 */
final class QuickiconUpdateStaysOffTest extends UnitTestCase
{
    public function testAnUpdateDoesNotSwitchThePluginOn(): void
    {
        $this->requireJoomla();
        require_once Files::path('src/plugins/plg_quickicon_kunena/script.php');

        $script = new class () extends PlgQuickiconKunenaInstallerScript {
            public int $enabled = 0;

            public function __construct()
            {
            }

            public function enablePlugin($pluginName): bool
            {
                $this->enabled++;

                return true;
            }
        };

        $script->postflight('update', null);
        $this->assertSame(0, $script->enabled);

        $script->postflight('install', null);
        $script->postflight('discover_install', null);
        $this->assertSame(2, $script->enabled);
    }
}
