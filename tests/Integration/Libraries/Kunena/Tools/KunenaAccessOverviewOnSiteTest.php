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

use Kunena\Forum\Libraries\Tools\KunenaAccessOverview;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The tool "Access overview" shows each category below its own section: all the sections came first, and the categories of all of them stood
 * below the last one.
 */
final class KunenaAccessOverviewOnSiteTest extends LibraryTestCase
{
    public function testACategoryStandsBelowItsOwnSection(): void
    {
        foreach ([[10, 0, 1], [20, 0, 2], [11, 10, 1], [12, 10, 2], [21, 20, 1], [13, 11, 1]] as [$id, $parent, $ordering]) {
            $this->insertRows('#__kunena_categories', [[
                'id' => $id, 'parentid' => $parent, 'ordering' => $ordering, 'name' => "C$id", 'alias' => "c$id", 'published' => 1, 'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}',
                'description' => '', 'headerdesc' => '', 'class_sfx' => '',
            ]]);
        }

        // The tables of the tests have no access levels.
        $this->getDBDriver()->setQuery('CREATE TEMPORARY TABLE #__viewlevels (id INT, title VARCHAR(100), rules VARCHAR(100))')->execute();

        try {
            $list = KunenaAccessOverview::listOnSite();
        } finally {
            $this->getDBDriver()->setQuery('DROP TEMPORARY TABLE #__viewlevels')->execute();
        }

        $this->assertSame([10 => 0, 11 => 1, 13 => 2, 12 => 1, 20 => 0, 21 => 1], array_column($list, 'depth', 'id'));
    }
}
