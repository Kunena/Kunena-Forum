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

namespace Kunena\Tests\Integration\Plugin\Privacy\Kunena;

use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Component\Privacy\Administrator\Table\RequestTable;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Plugin\Privacy\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The export of the data of a user (the privacy tools of Joomla) has his data, not the data of other users, and the removal of his
 * data leaves the data of the others.
 */
final class ExportDataOfOthersTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int USER = 42;

    private const int OTHER = 7;

    private ?Container $savedContainer = null;

    private ?KunenaConfig $savedConfig = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $root = \dirname(__DIR__, 5);

        require_once $root . '/src/plugins/plg_privacy_kunena/src/Helper/KunenaHelper.php';
        require_once $root . '/src/plugins/plg_privacy_kunena/src/Extension/Kunena.php';

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;

        // The recount of the thank yous reads the choice for the birthdate of a new profile: a bare configuration.
        $instance          = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->savedConfig = $instance->getValue();
        $instance->setValue(null, (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());

        // The tables of the inbox plugin, dropped after the test.
        foreach (explode(';', (string) file_get_contents($root . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql')) as $sql) {
            if (trim($sql) !== '') {
                $driver->setQuery($sql)->execute();
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer instanceof Container) {
            foreach (['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'] as $table) {
                $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
            }

            Factory::$container = $this->savedContainer;
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->savedConfig);
        }

        parent::tearDown();
    }

    private function user(): User
    {
        $user     = new User();
        $user->id = self::USER;

        return $user;
    }

    /**
     * The domains of the export of the user, as [name => [items as arrays]], and the names in their order.
     */
    private function export(): array
    {
        $domains = [];
        $event   = $this->createStub(ExportRequestEvent::class);
        $event->method('getUser')->willReturn($this->user());
        $event->method('addResult')->willReturnCallback(static function ($result) use (&$domains): void {
            $domains = $result;
        });

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $plugin->setDatabase($this->getDBDriver());
        $plugin->onPrivacyExportRequest($event);

        $items = [];
        $names = [];

        foreach ($domains as $domain) {
            $names[] = $domain->name;

            foreach ($domain->getItems() as $item) {
                $fields = [];

                foreach ($item->getFields() as $field) {
                    $fields[$field->name] = $field->value;
                }

                $items[$domain->name][] = $fields;
            }
        }

        return ['items' => $items, 'names' => $names];
    }

    /**
     * The inbox which he "sent" is his private messages, not the notifications which he caused: the subscribers of his topics, his
     * followers and the moderators were in it, with their ids and when they read them.
     */
    public function testTheSentInboxHasHisPrivateMessagesOnly(): void
    {
        // A private message of his to 7; and a notification of 7 about his reply (7 subscribed to the topic).
        // Not with insertRows(): the helper of the tests would empty the table before the next test, after it was dropped.
        foreach (
            [
            ['user_id' => self::OTHER, 'sender_id' => self::USER, 'type' => 'message', 'subject' => 'Hello', 'body' => 'Hi'],
            ['user_id' => self::OTHER, 'sender_id' => self::USER, 'type' => 'subscription', 'subject' => 'A topic of 7', 'body' => '', 'read_time' => 1234],
            ] as $row
        ) {
            $row = (object) $row;
            $this->getDBDriver()->insertObject('#__kunena_inbox', $row);
        }

        $sent = $this->export()['items']['kunena_user_inbox_sent'] ?? [];

        $this->assertSame(['message'], array_column($sent, 'type'));
        // Nor what 7 did with the message.
        $this->assertSame([[], []], [array_column($sent, 'read_time'), array_column($sent, 'deleted_recipient')]);
    }

    /**
     * His bans without the comments of the moderators (their ids and notes, which the site shows to the moderators only).
     */
    public function testHisBanHasNoCommentsOfTheModerators(): void
    {
        $this->insertRow('#__kunena_users_banned', [
            'userid'        => self::USER,
            'created_by'    => 1,
            'created_time'  => '2026-01-01 00:00:00',
            'reason_public' => 'Spam',
            'comments'      => '[{"userid":1,"time":1,"comment":"a note of the moderators"}]',
        ]);

        $bans = $this->export()['items']['kunena_user_banned'] ?? [];

        $this->assertCount(1, $bans);
        $this->assertSame('Spam', $bans[0]['reason_public']);
        $this->assertArrayNotHasKey('comments', $bans[0]);
    }

    /**
     * A post of his which 7 edited, and a post of 7 which he edited (as a moderator).
     */
    /**
     * His warnings without the moderator who gave each one: as for his bans, the export named the moderators.
     */
    public function testHisWarningsDoNotNameTheModerator(): void
    {
        $this->insertRow('#__kunena_warnings', ['user_id' => self::USER, 'moderator_id' => self::OTHER, 'points' => 2, 'reason' => 'Spam', 'created_time' => 1000]);

        $warnings = $this->export()['items']['kunena_user_warnings'] ?? [];

        $this->assertSame(['Spam'], array_column($warnings, 'reason'));
        $this->assertArrayNotHasKey('moderator_id', $warnings[0]);
    }

    private function edits(): void
    {
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'userid' => self::USER, 'subject' => 'His'],
            ['id' => 2, 'parent' => 0, 'thread' => 2, 'catid' => 2, 'userid' => self::OTHER, 'subject' => 'Of 7'],
        ]);
        $this->insertRows('#__kunena_messages_history', [
            ['id' => 1, 'message_id' => 1, 'edited_by' => self::OTHER, 'edited_time' => 1000, 'subject' => 'His', 'message' => 'his former text'],
            ['id' => 2, 'message_id' => 2, 'edited_by' => self::USER, 'edited_time' => 1000, 'subject' => 'Of 7', 'message' => 'the former text of 7'],
        ]);
    }

    /**
     * The edit history of his own posts (also the versions which a moderator made), not the former texts of the posts of others
     * which he edited as a moderator.
     */
    public function testTheEditsAreTheFormerVersionsOfHisPosts(): void
    {
        $this->edits();

        $edits = $this->export()['items']['kunena_user_edits'] ?? [];

        $this->assertSame(['his former text'], array_column($edits, 'message'));
    }

    /**
     * The removal keeps the versions which he made of the posts of others in their history, without his id: they were deleted.
     */
    public function testTheRemovalKeepsHisVersionsOfThePostsOfOthers(): void
    {
        $this->edits();

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($this->user());

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertEquals(
            [['id' => 1, 'edited_by' => self::OTHER], ['id' => 2, 'edited_by' => 0]],
            $this->fetchAll('SELECT id, edited_by FROM #__kunena_messages_history ORDER BY id'),
        );
    }

    /**
     * His votes, numbered by their poll: a row of the voters has no id (its key is the poll and the user), and the export read
     * one, with a warning for every vote (in the file of the export when the errors are shown).
     */
    public function testHisVotesAreExportedByTheirPoll(): void
    {
        $this->insertRow('#__kunena_polls', ['id' => 3, 'title' => 'A poll', 'threadid' => 1]);
        $this->insertRow('#__kunena_polls_users', ['pollid' => 3, 'userid' => self::USER, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 1]);

        $polls = $this->export()['items']['kunena_user_polls'] ?? [];

        $this->assertSame(['A poll'], array_column($polls, 'title'));
    }

    /**
     * Which topics he read, and his visits: the removal deletes both, the export had neither.
     */
    public function testTheExportHasWhatHeReadAndHisVisits(): void
    {
        foreach ([self::USER => 11, self::OTHER => 12] as $user => $topic) {
            $this->insertRow('#__kunena_user_read', ['user_id' => $user, 'topic_id' => $topic, 'category_id' => 2, 'message_id' => 5, 'time' => 1000]);
            $this->insertRow('#__kunena_sessions', ['userid' => $user, 'lasttime' => $topic, 'currvisit' => 2000]);
        }

        $items = $this->export()['items'];

        $this->assertSame([11], array_map(intval(...), array_column($items['kunena_user_read'] ?? [], 'topic_id')));
        $this->assertSame([11], array_map(intval(...), array_column($items['kunena_user_sessions'] ?? [], 'lasttime')));
    }

    /**
     * The notifications which wait have the names and the addresses of their recipients: his stayed in them.
     */
    public function testTheWaitingNotificationsDoNotNameHimAnyMore(): void
    {
        foreach ([1 => self::USER, 2 => '"' . self::USER . '"', 3 => self::USER . '1'] as $id => $user) {
            $this->insertRow('#__kunena_notifications_mailsqueue', [
                'id'           => $id, 'subject' => 'Topic', 'messageId' => 5, 'url' => '', 'categoryName' => '', 'once' => '0', 'sentusers' => '[]', 'send' => 0,
                'emailListJson' => '[{"id":' . $user . ',"email":"his@example.org"},{"id":7,"email":"other@example.org"}]',
            ]);
        }

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($this->user());
        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $lists = array_column($this->fetchAll('SELECT id, emailListJson FROM #__kunena_notifications_mailsqueue ORDER BY id'), 'emailListJson', 'id');

        $this->assertSame('[{"id":7,"email":"other@example.org"}]', $lists[1]);
        $this->assertSame($lists[1], $lists[2]);
        // Somebody else, whose number begins with his.
        $this->assertStringContainsString('his@example.org', $lists[3]);
    }

    /**
     * Every domain once: the topics which he started and the rows of his topics (subscriptions, favourites) had the same name.
     */
    public function testEveryDomainHasANameOfItsOwn(): void
    {
        $names = $this->export()['names'];

        $this->assertSame(array_unique($names), $names);
    }

    /**
     * The users whom he blocked in the inbox and the files of his private messages, without the name under which the server keeps a file:
     * the removal of his data deletes the blocks, the export had neither.
     */
    public function testTheInboxHasHisBlocksAndFiles(): void
    {
        $block = (object) ['user_id' => self::USER, 'blocked_id' => self::OTHER, 'created_time' => 5];
        $this->getDBDriver()->insertObject('#__kunena_inbox_blocks', $block);

        foreach ([self::USER => 'mine.pdf', self::OTHER => 'his.pdf'] as $user => $name) {
            $file = (object) ['inbox_id' => 1, 'user_id' => $user, 'filename' => $name, 'stored' => 'secretname'];
            $this->getDBDriver()->insertObject('#__kunena_inbox_attachments', $file);
        }

        $items = $this->export()['items'];

        $this->assertSame([self::OTHER], array_map(intval(...), array_column($items['kunena_user_inbox_blocks'] ?? [], 'blocked_id')));
        $this->assertSame(['mine.pdf'], array_column($items['kunena_user_inbox_attachments'] ?? [], 'filename'));
        $this->assertArrayNotHasKey('stored', $items['kunena_user_inbox_attachments'][0]);
    }

    /**
     * The messages which he reported (the plugin of the reports): the export names them, without the other reporters, and the removal
     * takes his id out of the lists, which keep their number.
     */
    public function testTheReportsAreExportedAndNameHimNoMoreAfterTheRemoval(): void
    {
        $root = \dirname(__DIR__, 5);
        $this->getDBDriver()->setQuery(str_replace(';', '', (string) file_get_contents($root . '/src/plugins/plg_kunena_reports/sql/install.mysql.utf8.sql')))->execute();

        try {
            foreach ([[1, [7, 42]], [2, [421, 7]], [3, [-1, 42, 8]]] as [$id, $reporters]) {
                $row = (object) ['message_id' => $id, 'topic_id' => 5, 'reports' => 2, 'reporters' => json_encode($reporters), 'created_time' => 1];
                $this->getDBDriver()->insertObject('#__kunena_reports', $row);
            }

            $reports = $this->export()['items']['kunena_user_reports'] ?? [];
            $event   = $this->createStub(RemoveDataEvent::class);
            $event->method('getUser')->willReturn($this->user());
            (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

            $lists = array_column($this->fetchAll('SELECT message_id, reporters FROM #__kunena_reports ORDER BY message_id'), 'reporters', 'message_id');
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS `#__kunena_reports`')->execute();
        }

        $this->assertEquals([['message_id' => 1], ['message_id' => 3]], $reports);
        $this->assertSame([1 => '[7,-1]', 2 => '[421,7]', 3 => '[-1,-2,8]'], $lists);
    }
    /**
     * His entries of the moderation log without the other person: a moderator got the e-mail address and the IP address of the spammers whom
     * he reported, and the private reasons of the bans.
     */
    public function testHisLogDoesNotTellAboutTheOthers(): void
    {
        $this->insertRow('#__kunena_logs', [
            'id'   => 1, 'type' => 1, 'user_id' => self::USER, 'target_user' => self::OTHER, 'ip' => '203.0.113.1', 'time' => 1, 'operation' => 'LOG_USER_REPORT_STOPFORUMSPAM',
            'data' => '{"email_reported":"spammer@example.org"}',
        ]);

        $logs = $this->export()['items']['kunena_user_logs'] ?? [];

        $this->assertSame(['LOG_USER_REPORT_STOPFORUMSPAM'], array_column($logs, 'operation'));
        $this->assertSame(['203.0.113.1'], array_column($logs, 'ip'));
        $this->assertSame([[], []], [array_column($logs, 'data'), array_column($logs, 'target_user')]);
    }
    /**
     * A report to StopForumSpam did not name its user: his address stayed in the log after the removal of his data.
     */
    public function testTheRemovalDeletesHisReportsToStopForumSpam(): void
    {
        foreach ([1 => 'Spammer@example.org', 2 => 'other@example.org'] as $id => $email) {
            $this->insertRow('#__kunena_logs', [
                'id'   => $id, 'type' => 1, 'user_id' => self::OTHER, 'target_user' => 0, 'ip' => '', 'time' => 1, 'operation' => 'LOG_USER_REPORT_STOPFORUMSPAM',
                'data' => json_encode(['user_ip_reported' => '203.0.113.1', 'username_reported' => 'x', 'email_reported' => $email]),
            ]);
        }

        $request        = (new ReflectionClass(RequestTable::class))->newInstanceWithoutConstructor();
        $request->email = 'spammer@example.org';
        $event          = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($this->user());
        $event->method('getRequest')->willReturn($request);

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertEquals([['id' => 2]], $this->fetchAll('SELECT id FROM #__kunena_logs'));
    }
}
