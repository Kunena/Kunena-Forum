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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaCategoryPermissions;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Copy category permissions" on a category which another administrator has open: his form has the old access, and its save put it back
 * without a word. As the other changes of the lists, the copy leaves such a category alone and says so.
 */
final class KunenaCategoryPermissionsCheckedOutTest extends ControllerTestCase
{
    public static array $result = [];

    protected function controller(): string
    {
        return (new class () {
            protected ?string $redirect = null;

            public function copy(): void
            {
                KunenaCategoryPermissionsCheckedOutTest::$result = KunenaCategoryPermissions::copyOnSite(2, [3, 4], false);
            }
        })::class;
    }

    public function testACategoryWhichAnotherAdministratorHasOpenIsLeftAlone(): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [10];
        $db               = $this->getDBDriver();
        $db->setQuery("UPDATE #__kunena_categories SET accesstype = 'joomla.level', access = IF(id = 2, 3, 1)")->execute();
        $db->setQuery('UPDATE #__kunena_categories SET checked_out = IF(id = 3, 20, 10), checked_out_time = ' . $db->quote(gmdate('Y-m-d H:i:s')) . ' WHERE id IN (3, 4)')->execute();

        $this->runTask('copy', 10, [], '', 'administrator');

        // The one which the administrator himself has open is changed.
        $this->assertSame(['changed' => 1, 'failed' => 1], self::$result);
        $this->assertSame([3 => 1, 4 => 3], array_map(intval(...), $this->column('#__kunena_categories', 'access', 'id IN (3, 4)')));
    }
}
