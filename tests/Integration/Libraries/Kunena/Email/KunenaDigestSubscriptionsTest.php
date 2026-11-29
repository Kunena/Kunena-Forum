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

namespace Kunena\Tests\Integration\Libraries\Kunena\Email;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The digest sends the collected posts of the topics and the categories which the user still subscribes to: a user who unsubscribed
 * after a post was collected (also with the link of an e-mail), or with the subscriptions off, got the post in the next digest.
 * (KunenaDigest::send() needs the mailer and a whole site: the rule which it asks is tested.)
 */
class KunenaDigestSubscriptionsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn () => $driver);
        $container->share('DatabaseDriver', static fn () => $driver);

        $instance    = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->saved = ['container' => Factory::$container, 'config' => $instance->getValue()];

        Factory::$container = $container;
        $this->config(['allowSubscriptions' => 1, 'topicSubscriptions' => 'every', 'categorySubscriptions' => 'post']);

        // User 42: subscribed to topic 1 and category 2, no more to topic 3 (unsubscribed) and category 4.
        $this->insertRows('#__kunena_user_topics', [
            ['user_id' => 42, 'topic_id' => 1, 'category_id' => 2, 'subscribed' => 1],
            ['user_id' => 42, 'topic_id' => 3, 'category_id' => 4, 'subscribed' => 0],
        ]);
        $this->insertRows('#__kunena_user_categories', [
            ['user_id' => 42, 'category_id' => 2, 'subscribed' => 1],
            ['user_id' => 42, 'category_id' => 4, 'subscribed' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container = $this->saved['container'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }

        parent::tearDown();
    }

    private function config(array $values): void
    {
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, $values);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
    }

    public function testOnlyTheCurrentSubscriptionsCount(): void
    {
        $this->assertSame(['topics' => [1 => true], 'categories' => [2 => true]], KunenaDigest::subscriptions(42, [1, 3], [2, 4]));
        $this->assertSame(['topics' => [], 'categories' => []], KunenaDigest::subscriptions(43, [1, 3], [2, 4]));
    }

    public function testNoneWithTheSubscriptionsOff(): void
    {
        $this->config(['allowSubscriptions' => 0, 'topicSubscriptions' => 'every', 'categorySubscriptions' => 'post']);

        $this->assertSame(['topics' => [], 'categories' => []], KunenaDigest::subscriptions(42, [1, 3], [2, 4]));

        $this->config(['allowSubscriptions' => 1, 'topicSubscriptions' => 'disabled', 'categorySubscriptions' => 'disabled']);

        $this->assertSame(['topics' => [], 'categories' => []], KunenaDigest::subscriptions(42, [1, 3], [2, 4]));
    }
}
