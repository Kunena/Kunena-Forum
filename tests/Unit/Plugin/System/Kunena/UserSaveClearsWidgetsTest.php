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

namespace Kunena\Tests\Unit\Plugin\System\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A member who is renamed or blocked in Joomla: the copies of the widgets (the latest member of the statistics) kept the old name or the link to the blocked
 * account, as they did for a deleted one. (The event needs a whole site: its code is read.)
 */
final class UserSaveClearsWidgetsTest extends UnitTestCase
{
    public function testTheCopiesAreForgottenAtTheSaveAndAtTheDelete(): void
    {
        $code  = Files::read('src/plugins/plg_system_kunena/src/Extension/Kunena.php');
        $save  = strpos($code, 'public function onUserAfterSave(');
        $login = strpos($code, 'public function onUserAfterLogin(');

        $this->assertStringContainsString('KunenaLayoutCache::clear();', substr($code, $save, $login - $save));
    }
}
