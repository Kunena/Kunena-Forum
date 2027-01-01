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

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Tools\KunenaPollsOverview;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * The tool "Polls overview" lists the newest polls which match the filter: the limit was taken before the filter, so on a forum with
 * more polls than the limit an older poll was in none of the filters.
 */
final class KunenaPollsOverviewLimitTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private ?Container $saved = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $this->saved        = Factory::$container;
        Factory::$container = $container;
    }

    protected function tearDown(): void
    {
        Factory::$container = $this->saved;

        parent::tearDown();
    }

    public function testAnOldPollIsFoundBehindTheNewestOnes(): void
    {
        // The oldest poll has ended; the others, as many as the limit and one more, are open.
        $polls = [['id' => 1, 'title' => 'Old', 'threadid' => 1, 'polltimetolive' => '2020-01-01 00:00:00']];

        for ($id = 2; $id <= KunenaPollsOverview::LIST_LIMIT + 2; $id++) {
            $polls[] = ['id' => $id, 'title' => "Poll $id", 'threadid' => $id, 'polltimetolive' => '1000-01-01 00:00:00'];
        }

        $this->insertRows('#__kunena_polls', $polls);

        $this->assertSame(['Old'], array_column(KunenaPollsOverview::listOnSite('ended', time()), 'title'));

        // The list still has its limit, the newest first.
        $open = KunenaPollsOverview::listOnSite('open', time());
        $this->assertCount(KunenaPollsOverview::LIST_LIMIT, $open);
        $this->assertSame(KunenaPollsOverview::LIST_LIMIT + 2, (int) $open[0]['id']);
    }
    public function testAMemberWithoutAVoteIsNoVoter(): void
    {
        $this->insertRow('#__kunena_polls', ['id' => 1, 'title' => 'Colour', 'threadid' => 1, 'polltimetolive' => '1000-01-01 00:00:00']);
        $this->insertRows('#__kunena_polls_users', [
            ['pollid' => 1, 'userid' => 10, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 1],
            ['pollid' => 1, 'userid' => 20, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 0],
        ]);

        $this->assertSame(1, (int) KunenaPollsOverview::listOnSite('open', time())[0]['voters']);
    }
}
