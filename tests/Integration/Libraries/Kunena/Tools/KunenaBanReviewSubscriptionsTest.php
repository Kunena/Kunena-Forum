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
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Tools\KunenaBanReview;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * A banned user whose subscription of a topic has had its e-mail (subscribed 2: notified once, still subscribed, the next e-mail
 * comes after a visit) is a banned user with a subscription: the review counted only 1, so the ban was not listed and the
 * subscription could not be taken away there.
 */
final class KunenaBanReviewSubscriptionsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $savedContainer = null;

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

        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;

        // A lifetime ban with a reason (no other problem), of a user subscribed to a topic which has had its e-mail.
        $this->insertRow('#__kunena_users_banned', [
            'id' => 1, 'userid' => 42, 'blocked' => 0, 'expiration' => KunenaBanReview::LIFETIME, 'created_by' => 1,
            'created_time' => '2026-01-01 00:00:00', 'reason_private' => 'Spam', 'reason_public' => 'Spam',
        ]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 42, 'topic_id' => 7, 'category_id' => 2, 'subscribed' => 2]);
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer !== null) {
            Factory::$container = $this->savedContainer;
        }

        parent::tearDown();
    }

    public function testASubscriptionWhichHadItsMailIsASubscription(): void
    {
        $review = KunenaBanReview::reviewOnSite(strtotime('2026-11-29 12:00:00 UTC'));

        $this->assertSame(1, $review['active']);
        $this->assertCount(1, $review['items'], 'The ban is listed.');
        $this->assertSame(['subscribed'], $review['items'][0]['problems']);
    }
}
