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

namespace Kunena\Tests\Integration\Component\Site\Controller\Topic\Modlog;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Site\Controller\Topic\Modlog\TopicModlogDisplay;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;

/**
 * The moderation log of a moderator of one category: the entry of a topic which was moved into a category which he may not read does not
 * tell the title which the topic has there now.
 */
final class TopicModlogDisplayMovedTopicTest extends ControllerTestCase
{
    private const int MODERATOR = 11;

    /**
     * The entries of the page which the last task has opened, by the id of their topic.
     */
    public static array $entries = [];

    protected function controller(): string
    {
        // The page, run as a task: with the user, the rights and the request of the test case.
        return (new class () {
            public mixed $redirect = null;

            public function show(): void
            {
                $app     = Factory::getApplication();
                $class   = new ReflectionClass(TopicModlogDisplay::class);
                $display = $class->newInstanceWithoutConstructor();

                foreach (['app' => $app, 'input' => $app->getInput(), 'options' => new Registry(), 'config' => KunenaConfig::getInstance()] as $name => $value) {
                    $class->getProperty($name)->setValue($display, $value);
                }

                $class->getMethod('before')->invoke($display);
                TopicModlogDisplayMovedTopicTest::$entries = array_column($class->getProperty('entries')->getValue($display), 'topic_subject', 'topic_id');
            }
        })::class;
    }

    public function testTheTitleOfATopicInACategoryOfOthersIsNotTold(): void
    {
        $this->user(self::MODERATOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        foreach ([1 => ['Open title', self::CATEGORY], 2 => ['Secret title', self::CLOSED_CATEGORY]] as $id => [$subject, $category]) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $category, 'subject' => $subject, 'hold' => 0, 'posts' => 1, 'language' => '*']);
            $this->insertRow('#__kunena_logs', [
                'id'   => $id, 'type' => KunenaLog::TYPE_MODERATION, 'user_id' => self::MODERATOR, 'category_id' => self::CATEGORY, 'topic_id' => $id, 'target_user' => 0,
                'time' => 1000, 'ip' => '', 'operation' => KunenaLog::LOG_TOPIC_MODERATE, 'data' => '{}',
            ]);
        }

        $this->runTask('show', self::MODERATOR, [], 'get', 'site');

        $this->assertSame([2 => null, 1 => 'Open title'], self::$entries);
    }
}
