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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message\Thankyou;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * An integration rewards a thank you (points, a notification) once per user and message. The record was in the cache of Joomla:
 * after a clean of the cache, a thank you which was taken back and given again was rewarded again.
 */
final class KunenaMessageThankyouRewardTest extends IntegrationTestCase implements DBTestInterface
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

        $this->container    = Factory::$container;
        Factory::$container = $container;

        DBTestHelper::markDirty('#__kunena_thankyou_rewards');
        KunenaMessageThankyouHelper::cleanup();
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$container = $this->container;
            KunenaMessageThankyouHelper::cleanup();
        }

        parent::tearDown();
    }

    public function testAThankYouIsRewardedOnce(): void
    {
        $this->assertTrue(KunenaMessageThankyouHelper::claimReward(43, 61));

        // The next request.
        KunenaMessageThankyouHelper::cleanup();

        $this->assertFalse(KunenaMessageThankyouHelper::claimReward(43, 61), 'Given again after it was taken back.');
        $this->assertTrue(KunenaMessageThankyouHelper::claimReward(44, 61), 'Another user.');
        $this->assertTrue(KunenaMessageThankyouHelper::claimReward(43, 62), 'Another message.');
        $this->assertCount(3, $this->fetchAll('SELECT message_id FROM #__kunena_thankyou_rewards'));
    }

    /**
     * A site can have JomSocial and EasySocial: the first one which asked took the reward of the other.
     */
    public function testEveryIntegrationOfTheRequestGetsTheSameAnswer(): void
    {
        $this->assertTrue(KunenaMessageThankyouHelper::claimReward(43, 61));
        $this->assertTrue(KunenaMessageThankyouHelper::claimReward(43, 61));

        // The next request: for none of them.
        KunenaMessageThankyouHelper::cleanup();

        $this->assertFalse(KunenaMessageThankyouHelper::claimReward(43, 61));
        $this->assertFalse(KunenaMessageThankyouHelper::claimReward(43, 61));
    }

    public function testAGuestOrNoMessageIsNotRewarded(): void
    {
        $this->assertFalse(KunenaMessageThankyouHelper::claimReward(0, 61));
        $this->assertFalse(KunenaMessageThankyouHelper::claimReward(43, 0));
        $this->assertSame([], $this->fetchAll('SELECT message_id FROM #__kunena_thankyou_rewards'));
    }
}
