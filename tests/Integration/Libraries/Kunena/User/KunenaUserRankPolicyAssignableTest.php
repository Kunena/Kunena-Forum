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

namespace Kunena\Tests\Integration\Libraries\Kunena\User;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\User\KunenaUserRankPolicy;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * The rank which the user has stays a choice of the list, also when it is a special rank no more (unmarked in the backend since):
 * the list preselected "No rank given" then, and a moderator who changed nothing else and clicked "Change rank" took the rank away.
 */
final class KunenaUserRankPolicyAssignableTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $this->container    = Factory::$container;
        Factory::$container = $container;

        $this->insertRows('#__kunena_ranks', [
            ['rankId' => 2, 'rankTitle' => 'Special', 'rankSpecial' => 1],
            ['rankId' => 3, 'rankTitle' => 'Former special', 'rankSpecial' => 0],
            ['rankId' => 4, 'rankTitle' => 'By posts', 'rankSpecial' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->container !== null) {
            Factory::$container = $this->container;
        }

        parent::tearDown();
    }

    public function testTheRankOfTheUserStaysAChoice(): void
    {
        $this->assertSame([2 => 'Special', 3 => 'Former special'], KunenaUserRankPolicy::getAssignableRanks(3));
    }

    public function testOnlyTheSpecialRanksWithoutARankOfTheUser(): void
    {
        $this->assertSame([2 => 'Special'], KunenaUserRankPolicy::getAssignableRanks());
        $this->assertSame([2 => 'Special'], KunenaUserRankPolicy::getAssignableRanks(0));
        // A rank which was deleted is no choice.
        $this->assertSame([2 => 'Special'], KunenaUserRankPolicy::getAssignableRanks(9));
    }
}
