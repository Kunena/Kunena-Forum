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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The search for unapproved or deleted posts in a section "with its subcategories", by the moderator of one of these subcategories.
 */
final class KunenaMessageHelperLatestOfSectionTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    protected function controller(): string
    {
        // Not a real controller: it calls the helper in the request of a user.
        return (new class () {
            public static array $found = [];

            public ?string $redirect = null;

            public function unapproved(): void
            {
                self::$found = KunenaMessageHelper::getLatestMessages([1], 0, 10, ['mode' => 'unapproved', 'childforums' => true, 'starttime' => -1, 'language' => 'all']);
            }
        })::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::MODERATOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        foreach ([1 => self::CATEGORY, 2 => self::OTHER_CATEGORY] as $id => $category) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $category, 'subject' => 'Topic', 'hold' => 0, 'first_post_id' => $id]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => $category, 'userid' => 0, 'name' => 'Guest', 'subject' => 'Topic', 'hold' => 1, 'time' => 1000]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'waiting']);
        }
    }

    public function testThePostsOfHisSubcategoryAndNoOthers(): void
    {
        $this->assertSame([self::SECTION], array_values(array_unique($this->column('#__kunena_categories', 'parentid', 'id IN (2, 3)'))));

        $this->runTask('unapproved', self::MODERATOR, ['view' => 'search'], '', 'site');
        [$total, $messages] = $this->controller()::$found;

        $this->assertSame([1, [1]], [(int) $total, array_map(intval(...), array_keys($messages))]);
    }

    /**
     * A reply which waited when its topic was deleted can not be approved before the topic is restored: it is not in the lists of a moderator.
     */
    public function testNotThePostsOfATopicInTheTrash(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET hold = 3 WHERE id = 1')->execute();
        $this->runTask('unapproved', self::MODERATOR, ['view' => 'search'], '', 'site');

        $this->assertSame([0, []], [(int) $this->controller()::$found[0], $this->controller()::$found[1]]);
        $this->assertSame(1, (new KunenaMessageFinder())->filterByHold([1])->filterNotInTrash()->count());
    }
}
