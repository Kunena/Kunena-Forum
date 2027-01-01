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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * One failed read of the first or last post of a topic is read again: neither the topic goes, nor does an action stop halfway.
 */
final class FailedReadOfEdgePostTest extends ControllerTestCase
{
    private const string EDGE = '/SELECT \*.*kunena_messages_text.*m`\.`time` = \(/s';

    protected array $superUsers = [10];

    private ?FailingQueryDriver $driver = null;

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        \defined('KPATH_SITE') || \define('KPATH_SITE', JPATH_ROOT . '/components/com_kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        array_map($this->user(...), [10, 20]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();
        $this->driver = FailingQueryDriver::install($this->getDBDriver());
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        parent::tearDown();
    }

    private function topic(int $posts): void
    {
        foreach (range(1, $posts) as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id > 1 ? 1 : 0, 'thread' => 1, 'catid' => 2, 'userid' => 20, 'name' => 'Author', 'subject' => 'Topic', 'time' => 1000 + $id, 'hold' => 0, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'hold' => 0, 'posts' => $posts, 'language' => '*', 'first_post_id' => 1, 'first_post_time' => 1001, 'first_post_userid' => 20, 'last_post_id' => $posts, 'last_post_time' => 1000 + $posts, 'last_post_userid' => 20]);
    }

    private function rows(string $sql): array
    {
        return array_map(static fn (array $row): string => implode('|', $row), $this->fetchAll($sql));
    }

    /**
     * How often the read fails: once, or also the second time.
     */
    public static function failures(): array
    {
        return ['once' => [1], 'twice' => [2]];
    }

    #[DataProvider('failures')]
    public function testThePrivateTextOfADeletedPostGoesWithIt(int $times): void
    {
        $this->topic(3);
        $this->insertRow('#__kunena_private', ['id' => 1, 'author_id' => 20, 'body' => 'SECRET']);
        $this->insertRow('#__kunena_private_post_map', ['private_id' => 1, 'message_id' => 3]);
        $this->driver->pattern = self::EDGE;
        $this->driver->times   = $times;
        $this->runTask('permdelete', 10, ['mesid' => 3, 'id' => 1, 'catid' => 2], 'get', 'site');

        $this->assertGreaterThanOrEqual($times, $this->driver->seen);
        $this->assertSame(['1', '2'], $this->rows('SELECT id FROM #__kunena_messages ORDER BY id'));
        $this->assertSame(['1', '2'], $this->rows('SELECT mesid FROM #__kunena_messages_text ORDER BY mesid'));
        $this->assertSame([], $this->rows('SELECT id FROM #__kunena_private'));

        if ($times === 1) {
            $this->assertSame(['1|2|1|2'], $this->rows('SELECT id, posts, first_post_id, last_post_id FROM #__kunena_topics'));
        }
    }

    public static function reads(): array
    {
        return [[1], [2], [3], [4]];
    }

    #[DataProvider('reads')]
    public function testASplitHasTheRightPosts(int $at): void
    {
        $this->topic(4);
        $this->runTask('undelete', 10, ['id' => 99999999], 'wrong', 'site');
        $this->driver->pattern = self::EDGE;
        $this->driver->at      = $at;
        KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(2), '3,4', false, 'New');

        $this->assertSame(['1|2|1|2', '2|2|3|4'], $this->rows('SELECT id, posts, first_post_id, last_post_id FROM #__kunena_topics ORDER BY id'));
    }
}
