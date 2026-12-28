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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The repairs of the diagnostics of the backend on the real tables:
 * - an upload which waits for its message (mesid 0) is no orphaned attachment: it was listed and deleted, and the post lost its file;
 * - a topic with a wrong poll is repaired, not deleted: deleting it left its messages without a topic (and the next repair deleted
 *   them).
 */
class KunenaDiagnosticsRepairsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private ?Container $savedContainer = null;

    /**
     * @return  string[]
     */
    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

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

        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer !== null) {
            Factory::$container = $this->savedContainer;
        }

        parent::tearDown();
    }

    private function attachment(int $id, int $mesid): void
    {
        $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => $mesid, 'userid' => 42, 'folder' => 'media/kunena/attachments/42',
            'filetype' => 'text/plain', 'filename' => "f$id.txt"]);
    }

    public function testAnUploadWhichWaitsForItsMessageIsNoOrphan(): void
    {
        // The upload 1 waits for its message, the attachment 2 is of the message 5 which is gone.
        $this->attachment(1, 0);
        $this->attachment(2, 5);

        $this->assertSame(1, KunenaDiagnostics::count('attachmentOrphaned'));

        KunenaDiagnostics::delete('attachmentOrphaned');

        $this->assertSame([['id' => 1]], $this->fetchAll('SELECT id FROM #__kunena_attachments ORDER BY id'));
    }

    /**
     * The recount takes the owner off a topic which waits for approval or is in the trash (its author has no published post there): those
     * topics were listed as a problem, again after each repair.
     */
    public function testOnlyAPublishedTopicWithoutAnOwnerIsAProblem(): void
    {
        $this->insertRow('#__users', ['id' => 4242, 'name' => 'Author', 'username' => 'author4242', 'params' => '']);

        foreach ([0, 1, 2, 3] as $hold) {
            $this->insertRow('#__kunena_topics', ['id' => 50 + $hold, 'category_id' => 2, 'subject' => "Hold $hold", 'hold' => $hold, 'first_post_userid' => 4242]);
        }

        $this->assertSame([50], array_map('intval', array_column(KunenaDiagnostics::getItems('topicsOwnersOrphaned'), 'id')));
    }

    /**
     * A message gets the category of its topic, and Smart Search is told of it: it kept the access of the old category.
     */
    public function testAMessageInTheWrongCategoryIsRepairedAndIndexedAgain(): void
    {
        $dispatcher = new Dispatcher();
        $told       = [];
        $dispatcher->addListener('onKunenaAfterSave', static function ($event) use (&$told): void {
            $told[] = (int) $event->getArgument(1)->id;
        });
        Factory::$container->share(DispatcherInterface::class, static fn () => $dispatcher);
        $plugins = new ReflectionProperty(PluginHelper::class, 'plugins');
        $before  = $plugins->getValue();
        $plugins->setValue(null, []);
        $saved       = Factory::$application;
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        Factory::$application = $application;
        // The message reads the configuration: a bare one.
        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $savedConfig = $config->getValue();
        $config->setValue(null, (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());

        $this->insertRow('#__kunena_topics', ['id' => 10, 'category_id' => 2, 'subject' => 'Topic']);
        $this->insertRows('#__kunena_messages', [
            ['id' => 11, 'parent' => 0, 'thread' => 10, 'catid' => 2, 'subject' => 'Right', 'time' => 1000],
            ['id' => 12, 'parent' => 11, 'thread' => 10, 'catid' => 3, 'subject' => 'Wrong', 'time' => 1100],
        ]);
        $this->insertRows('#__kunena_messages_text', [['mesid' => 11, 'message' => 'Right'], ['mesid' => 12, 'message' => 'Wrong']]);

        try {
            $this->assertTrue(KunenaDiagnostics::fix('messageWrongCategory'));
        } finally {
            $plugins->setValue(null, $before);
            Factory::$application = $saved;
            $config->setValue(null, $savedConfig);
            (new ReflectionProperty(KunenaMessageHelper::class, '_instances'))->setValue(null, []);
        }

        $this->assertSame([2, 2], array_map('intval', array_column($this->fetchAll('SELECT catid FROM #__kunena_messages ORDER BY id'), 'catid')));
        $this->assertSame([12], $told);
    }

    public function testATopicWhosePollIsMissingForgetsThePollAndStays(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 10, 'category_id' => 2, 'subject' => 'Poll gone', 'poll_id' => 3]);

        $this->assertFalse(KunenaDiagnostics::canDelete('topicMissingPoll'));
        $this->assertTrue(KunenaDiagnostics::fix('topicMissingPoll'));

        $this->assertSame([['id' => 10, 'poll_id' => 0]], $this->fetchAll('SELECT id, poll_id FROM #__kunena_topics'));
    }

    public function testAPollWhichItsTopicDoesNotUseGoesToTheTopicWhichUsesIt(): void
    {
        // A split gave the poll 4 to the new topic 21; the poll still names the topic 20, which has no poll any more.
        $this->insertRows('#__kunena_topics', [
            ['id' => 20, 'category_id' => 2, 'subject' => 'Source', 'poll_id' => 0],
            ['id' => 21, 'category_id' => 2, 'subject' => 'New', 'poll_id' => 4],
        ]);
        $this->insertRow('#__kunena_polls', ['id' => 4, 'title' => 'Poll', 'threadid' => 20]);

        $this->assertFalse(KunenaDiagnostics::canDelete('topicPollMismatch'));
        $this->assertTrue(KunenaDiagnostics::fix('topicPollMismatch'));

        $this->assertSame([['threadid' => 21]], $this->fetchAll('SELECT threadid FROM #__kunena_polls'));
        $this->assertSame([['id' => 20, 'poll_id' => 0], ['id' => 21, 'poll_id' => 4]], $this->fetchAll('SELECT id, poll_id FROM #__kunena_topics ORDER BY id'));
        $this->assertSame(0, KunenaDiagnostics::count('topicPollMismatch'));
    }

    public function testATopicWhichNamesThePollOfAnotherTopicForgetsIt(): void
    {
        // The poll 5 is of the topic 30, which uses it; the topic 31 names it too.
        $this->insertRows('#__kunena_topics', [
            ['id' => 30, 'category_id' => 2, 'subject' => 'Owner', 'poll_id' => 5],
            ['id' => 31, 'category_id' => 2, 'subject' => 'Other', 'poll_id' => 5],
        ]);
        $this->insertRow('#__kunena_polls', ['id' => 5, 'title' => 'Poll', 'threadid' => 30]);

        KunenaDiagnostics::fix('topicPollMismatch');

        $this->assertSame([['threadid' => 30]], $this->fetchAll('SELECT threadid FROM #__kunena_polls'));
        $this->assertSame([['id' => 30, 'poll_id' => 5], ['id' => 31, 'poll_id' => 0]], $this->fetchAll('SELECT id, poll_id FROM #__kunena_topics ORDER BY id'));
    }

    /**
     * Three private posts: the first of the post 5 which exists, the second of the post 9 which is gone, the third without a post.
     */
    private function privatePosts(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 5, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'subject' => 'Post', 'time' => 1000]);

        foreach ([1 => 5, 2 => 9, 3 => 0] as $id => $message) {
            $this->insertRow('#__kunena_private', ['id' => $id, 'author_id' => 42, 'created_at' => '2026-01-01 00:00:00', 'subject' => 'Private', 'body' => "Secret $id", 'params' => '']);
            $this->insertRow('#__kunena_private_user_map', ['private_id' => $id, 'user_id' => 42]);
            $this->insertRow('#__kunena_private_attachment_map', ['private_id' => $id, 'attachment_id' => 70 + $id]);

            if ($message) {
                $this->insertRow('#__kunena_private_post_map', ['private_id' => $id, 'message_id' => $message]);
            }
        }
    }

    /**
     * The private posts which are left, in each of their tables.
     */
    private function privateLeft(): array
    {
        $ids = fn (string $table, string $column): array => array_map('intval', array_column($this->fetchAll("SELECT $column FROM $table ORDER BY $column"), $column));

        return [
            'private'     => $ids('#__kunena_private', 'id'),
            'posts'       => $ids('#__kunena_private_post_map', 'private_id'),
            'users'       => $ids('#__kunena_private_user_map', 'private_id'),
            'attachments' => $ids('#__kunena_private_attachment_map', 'private_id'),
        ];
    }

    /**
     * A private post whose post of the forum is gone is found and deleted (a post deleted for good left its private post, with
     * its text, behind until Kunena 8.0; nothing found it). Its recipients and links are for the checks which follow it.
     */
    public function testAPrivatePostWhosePostIsGoneIsDeleted(): void
    {
        $this->privatePosts();

        $this->assertContains('privateOrphaned', KunenaDiagnostics::getList());
        $this->assertSame(2, KunenaDiagnostics::count('privateOrphaned'));

        KunenaDiagnostics::delete('privateOrphaned');

        $this->assertSame([1], $this->privateLeft()['private']);
        $this->assertSame(0, KunenaDiagnostics::count('privateOrphaned'));
    }

    /**
     * The upgrade to Kunena 8.0 removes them, with their recipients and links.
     */
    public function testTheUpgradeRemovesThePrivatePostsWhosePostIsGone(): void
    {
        $this->privatePosts();

        $queries = array_filter(
            array_map('trim', preg_split('/\R/', file_get_contents(\dirname(__DIR__, 5) . '/src/admin/sql/updates/mysql/8.0.0-DEV.sql'))),
            static fn (string $line): bool => str_starts_with($line, 'DELETE a FROM `#__kunena_private')
        );

        $this->assertCount(4, $queries);

        foreach ($queries as $query) {
            $this->getDBDriver()->setQuery(rtrim($query, ';'))->execute();
        }

        $this->assertSame(['private' => [1], 'posts' => [1], 'users' => [1], 'attachments' => [1]], $this->privateLeft());
    }

    /**
     * A published topic whose posts are all deleted gets the state of its posts: deleted (it is in the trash). The recount of the
     * repair gave it the state 4, which nothing knows, so it was in no list and not in the trash either (and the check passed).
     */
    public function testATopicWhosePostsAreDeletedIsDeleted(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => 'category', 'published' => 1]);
        $this->insertRow('#__kunena_topics', ['id' => 40, 'category_id' => 2, 'subject' => 'Shown empty', 'hold' => 0, 'posts' => 1, 'first_post_id' => 41, 'last_post_id' => 41]);
        $this->insertRow('#__kunena_messages', ['id' => 41, 'parent' => 0, 'thread' => 40, 'catid' => 2, 'subject' => 'Shown empty', 'time' => 1000, 'hold' => 2]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 41, 'message' => 'Deleted']);

        $this->assertSame(1, KunenaDiagnostics::count('topicShownEmpty'));
        $this->assertTrue(KunenaDiagnostics::fix('topicShownEmpty'));

        $this->assertSame(2, (int) $this->fetchAll('SELECT hold FROM #__kunena_topics WHERE id = 40')[0]['hold']);
        $this->assertSame(0, KunenaDiagnostics::count('topicShownEmpty'));
    }

    /**
     * A poll whose topic is gone but which another topic shows is no orphan: the fix of topicPollMismatch gives it that topic. The
     * delete of pollOrphaned took it (with no guard on the topics which show it), and the topic lost its poll and its votes.
     */
    public function testAPollWhichATopicShowsIsNoOrphan(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 50, 'category_id' => 2, 'subject' => 'Shows the poll', 'poll_id' => 6]);
        $this->insertRow('#__kunena_polls', ['id' => 6, 'title' => 'Poll', 'threadid' => 999]);
        $this->insertRow('#__kunena_polls', ['id' => 7, 'title' => 'Orphan', 'threadid' => 998]);

        $this->assertSame(1, KunenaDiagnostics::count('pollOrphaned'));
        KunenaDiagnostics::delete('pollOrphaned');

        $this->assertSame([6], array_map('intval', array_column($this->fetchAll('SELECT id FROM #__kunena_polls ORDER BY id'), 'id')));
    }

    /**
     * A user who removed his avatar has an empty avatar, one who never had one NULL: both are fine, and the diagnostics listed the first as
     * a problem after each removal.
     */
    public function testAnEmptyAvatarIsNoProblem(): void
    {
        $this->assertNotContains('userAvatarOrphaned', KunenaDiagnostics::getList());
    }

    /**
     * The rating of a topic is stored with it: it kept the removed ratings, and nothing repaired it.
     */
    public function testTheTopicsAreRatedWithoutTheRemovedRatings(): void
    {
        $this->insertRow('#__users', ['id' => 4343, 'name' => 'Rater', 'username' => 'rater4343', 'params' => '']);
        $this->insertRow('#__kunena_topics', ['id' => 60, 'category_id' => 2, 'subject' => 'Rated', 'rating' => 3]);
        $this->insertRow('#__kunena_rate', ['topic_id' => 60, 'userid' => 4343, 'rate' => 1, 'time' => '2026-01-01 00:00:00']);
        $this->insertRow('#__kunena_rate', ['topic_id' => 60, 'userid' => 99999999, 'rate' => 5, 'time' => '2026-01-01 00:00:00']);

        $this->assertTrue(KunenaDiagnostics::delete('ratingUserOrphaned'));
        $this->assertSame(0, KunenaDiagnostics::count('ratingUserOrphaned'));
        $this->assertSame([['rating' => 1]], $this->fetchAll('SELECT rating FROM #__kunena_topics WHERE id = 60'));
    }

    /**
     * The owner of a topic has his posts in it: his row was made with none, and the check of the posts of the users then took them off
     * his number of posts.
     */
    public function testTheOwnerOfATopicHasHisPosts(): void
    {
        $this->insertRow('#__users', ['id' => 4444, 'name' => 'Owner', 'username' => 'owner4444', 'params' => '']);
        $this->insertRow('#__kunena_topics', ['id' => 70, 'category_id' => 2, 'subject' => 'Imported', 'first_post_id' => 700, 'first_post_userid' => 4444]);
        $this->insertRow('#__kunena_messages', ['id' => 700, 'parent' => 0, 'thread' => 70, 'catid' => 2, 'userid' => 4444, 'subject' => 'Imported', 'time' => 1000]);
        // The first post of this one is gone.
        $this->insertRow('#__kunena_topics', ['id' => 71, 'category_id' => 2, 'subject' => 'No post', 'first_post_id' => 710, 'first_post_userid' => 4444]);

        $this->assertTrue(KunenaDiagnostics::fix('topicsOwnersOrphaned'));
        $this->assertSame(
            [
                ['topic_id' => 70, 'posts' => 1, 'last_post_id' => 700, 'owner' => 1],
                ['topic_id' => 71, 'posts' => 0, 'last_post_id' => 0, 'owner' => 1],
            ],
            $this->fetchAll('SELECT topic_id, posts, last_post_id, owner FROM #__kunena_user_topics WHERE user_id = 4444 ORDER BY topic_id')
        );
        $this->assertSame(0, KunenaDiagnostics::count('topicsOwnersOrphaned'));
    }

    /**
     * A reply which was sent while its topic was moved is in the link of the moved topic: it goes to the topic. Its link was deleted, and the post
     * with the next check.
     */
    public function testThePostsInALinkGoToItsTopic(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 90, 'category_id' => 3, 'subject' => 'Moved', 'posts' => 1, 'first_post_id' => 900, 'last_post_id' => 900]);
        $this->insertRow('#__kunena_topics', ['id' => 91, 'category_id' => 2, 'subject' => 'Moved', 'moved_id' => 90]);
        // The topic of this link is gone.
        $this->insertRow('#__kunena_topics', ['id' => 92, 'category_id' => 2, 'subject' => 'Gone', 'moved_id' => 99999999]);

        foreach ([900 => [90, 3], 901 => [91, 2], 902 => [92, 2]] as $id => [$topic, $category]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $topic, 'catid' => $category, 'userid' => 0, 'subject' => 'Moved', 'time' => $id]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Text $id"]);
        }

        $this->assertFalse(KunenaDiagnostics::canDelete('movedAndMessages'));
        $this->assertTrue(KunenaDiagnostics::canFix('movedAndMessages'));
        $this->assertTrue(KunenaDiagnostics::fix('movedAndMessages'));
        $this->assertSame(
            [['id' => 900, 'thread' => 90, 'catid' => 3], ['id' => 901, 'thread' => 90, 'catid' => 3], ['id' => 902, 'thread' => 92, 'catid' => 2]],
            $this->fetchAll('SELECT id, thread, catid FROM #__kunena_messages ORDER BY id')
        );
        $this->assertSame([['posts' => 2, 'last_post_id' => 901]], $this->fetchAll('SELECT posts, last_post_id FROM #__kunena_topics WHERE id = 90'));
    }

    /**
     * A post in the link of a topic which is in the trash, or which waits for approval, does not bring that topic back; and its author has it
     * once: the row of the link kept the post too.
     */
    public function testThePostsInALinkTakeTheStateOfTheirTopic(): void
    {
        $this->insertRow('#__users', ['id' => 4545, 'name' => 'Ann', 'username' => 'ann', 'email' => 'ann@example.org', 'params' => '']);

        foreach ([90 => 2, 80 => 1, 70 => 0] as $topic => $hold) {
            $this->insertRow('#__kunena_topics', ['id' => $topic, 'category_id' => 3, 'subject' => 'Moved', 'hold' => $hold, 'first_post_id' => $topic * 10]);
            $this->insertRow('#__kunena_topics', ['id' => $topic + 1, 'category_id' => 2, 'subject' => 'Moved', 'moved_id' => $topic]);

            foreach ([$topic * 10 => [$topic, 3, $hold], $topic * 10 + 1 => [$topic + 1, 2, 0], $topic * 10 + 2 => [$topic + 1, 2, 1]] as $id => [$thread, $category, $state]) {
                $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $thread, 'catid' => $category, 'userid' => 4545, 'subject' => 'Moved', 'time' => $id, 'hold' => $state]);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Text $id"]);
            }

            $this->insertRow('#__kunena_user_topics', ['user_id' => 4545, 'topic_id' => $topic + 1, 'category_id' => 2, 'posts' => 1, 'last_post_id' => $topic * 10 + 1]);
        }

        $this->assertTrue(KunenaDiagnostics::fix('movedAndMessages'));
        $this->assertSame(
            [['id' => 70, 'hold' => 0], ['id' => 80, 'hold' => 1], ['id' => 90, 'hold' => 2]],
            $this->fetchAll('SELECT id, hold FROM #__kunena_topics WHERE moved_id = 0 ORDER BY id')
        );
        // The replies which wait for approval stay so; the visible ones are as their topic, with the time of the delete for the clean-up of the trash.
        $this->assertSame(
            [['id' => 701, 'hold' => 0, 'timed' => 0], ['id' => 702, 'hold' => 1, 'timed' => 0], ['id' => 801, 'hold' => 1, 'timed' => 0],
                ['id' => 802, 'hold' => 1, 'timed' => 0], ['id' => 901, 'hold' => 2, 'timed' => 1], ['id' => 902, 'hold' => 1, 'timed' => 0]],
            $this->fetchAll('SELECT id, hold, deleted_time > 0 AS timed FROM #__kunena_messages WHERE id % 10 > 0 ORDER BY id')
        );
        // Two visible posts, both in topic 70.
        $this->assertSame([['posts' => 2]], $this->fetchAll('SELECT CAST(SUM(posts) AS SIGNED) AS posts FROM #__kunena_user_topics WHERE user_id = 4545'));
    }
}
