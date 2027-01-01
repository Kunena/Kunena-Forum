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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The option "Deleted Topics" of the menu items of the topic and post lists: also the deleted ones, but only of the categories where the
 * reader sees them, so that the total has none which the list leaves out.
 */
final class KunenaFinderSeenDeletedTest extends LibraryTestCase
{
    protected array $settings = ['threadsPerPage' => 20, 'messagesPerPage' => 20];

    public static function finders(): array
    {
        return ['topics' => [KunenaTopicFinder::class], 'posts' => [KunenaMessageFinder::class]];
    }

    #[DataProvider('finders')]
    public function testTheDeletedOnesOfTheCategoriesWhereTheReaderSeesThem(string $class): void
    {
        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([]);
        $access->method('filterSeeDeleted')->willReturnOnConsecutiveCalls([2 => true], []);
        $this->replace(KunenaAccess::class, 'instance', $access);
        $this->replace(KunenaCategoryHelper::class, '_instances', []);

        // Published, waiting, deleted and deleted with the topic, in the category 2 and in the category 3.
        foreach ([2, 3] as $category) {
            foreach ([0, 1, 2, 3] as $hold) {
                $id = $category * 10 + $hold;
                $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $category, 'subject' => 'T', 'hold' => $hold]);
                $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => $category, 'subject' => 'T', 'hold' => $hold]);
            }
        }

        // The administrator of the category 2, then a member who sees no deleted ones.
        foreach ([[20, 22, 23, 30], [20, 30]] as $expected) {
            $finder = (new $class())->filterByHold([0])->filterBySeenDeleted(KunenaUserHelper::get(0))->filterByCategories([2, 3]);

            $this->assertSame(\count($expected), $finder->count());
        }
    }

    /**
     * The controllers gave the finder the text "0,2,3" as one state, which is the state 0.
     */
    public function testTheListsReadTheOption(): void
    {
        foreach (['Topic/Listing/Recent/TopicListingRecentDisplay', 'Topic/Listing/User/TopicListingUserDisplay', 'Message/Listing/Recent/MessageListingRecentDisplay'] as $file) {
            $code = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/site/src/Controller/' . $file . '.php');

            $this->assertStringContainsString("'topics_deletedtopics'", $code, $file);
            $this->assertStringContainsString('$finder->filterBySeenDeleted(', $code, $file);
            $this->assertStringNotContainsString("'0,2,3'", $code, $file);
        }
    }
}
