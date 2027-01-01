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
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * A member who makes his own post anonymous with an edit: the moderation log, which the moderators of the category read, does not name
 * him with the topic of an anonymous post.
 */
final class TopicControllerAnonymousEditLogTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['privateMessage' => 1, 'logModeration' => 1, 'pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The file of the parser loads its library.
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        // The parser of the checks of the text reads the settings of the template.
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::AUTHOR);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowAnonymous = 1')->execute();
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic',
            'time' => 1000, 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
    }

    private function edit(int $anonymous): array
    {
        $this->runTask('edit', self::AUTHOR, ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed text', 'anonymous' => $anonymous], 'post', 'site');
        $this->assertSame([['message' => 'Changed text']], $this->fetchAll('SELECT message FROM #__kunena_messages_text'), json_encode($this->messages));

        return array_map(static fn ($entry): array => [$entry->getData()['operation'], (int) $entry->getData()['type']], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
    }

    public function testTheEditOfAnOwnPostIsAnAction(): void
    {
        $this->assertSame([[KunenaLog::LOG_POST_EDIT, KunenaLog::TYPE_ACTION]], $this->edit(0));
    }

    public function testTheEditWhichMakesThePostAnonymousDoesNotNameItsAuthor(): void
    {
        $this->assertSame([], $this->edit(1));
        $this->assertSame([1 => 0], $this->column('#__kunena_messages', 'userid'));
    }

    /**
     * An imported post can have the e-mail address of its author.
     */
    public function testTheAnonymousPostHasNoAddressOfItsAuthor(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET email = 'author@example.org', ip = '192.0.2.1'")->execute();
        $this->edit(1);

        $this->assertSame([['email' => '', 'ip' => '']], $this->fetchAll('SELECT email, ip FROM #__kunena_messages'));
    }

    /**
     * The author was warned for the post: the warning in his profile still linked to it, and told who wrote it.
     */
    public function testTheWarningDoesNotLinkToThePostAnyMore(): void
    {
        foreach ([[1, self::AUTHOR, 1], [2, self::AUTHOR, 9], [3, 7, 1]] as [$id, $user, $post]) {
            $this->insertRow('#__kunena_warnings', ['id' => $id, 'user_id' => $user, 'moderator_id' => 90, 'message_id' => $post, 'points' => 1, 'reason' => 'Rude']);
        }

        $this->edit(1);

        $this->assertSame([1 => 0, 2 => 9, 3 => 1], $this->column('#__kunena_warnings', 'message_id'));
    }

    /**
     * The notices of the post in the inbox of others named the author: "Author wrote in the topic", with his avatar.
     */
    public function testTheNoticesInTheInboxDoNotNameTheAuthor(): void
    {
        $driver = $this->getDBDriver();
        $create = explode(';', (string) file_get_contents(\dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql'))[0];
        $driver->setQuery('DROP TABLE IF EXISTS #__kunena_inbox')->execute();
        $driver->setQuery($create)->execute();

        try {
            $driver->setQuery("INSERT INTO #__kunena_inbox (id, user_id, sender_id, type, body, message_id)
                VALUES (1, 7, 42, 'subscription', '', 1), (2, 42, 7, 'thanks', '', 1), (3, 7, 42, 'subscription', '', 2), (4, 7, 42, 'message', '', 1), (5, 7, 42, 'follow', '', 1), (6, 7, 42, 'follow', '', 2)")->execute();
            $this->edit(1);

            $this->assertSame([1 => 0, 2 => 7, 3 => 42, 4 => 42, 6 => 42], array_map(intval(...), $this->column('#__kunena_inbox', 'sender_id')));
        } finally {
            $driver->setQuery('DROP TABLE IF EXISTS #__kunena_inbox')->execute();
        }
    }

    /**
     * The name of the author is cut to 35 characters for a post without a user: it was the name of no account then, and stayed.
     */
    public function testAnAnonymousReplyDoesNotHaveTheNameOfItsAuthor(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__users SET name = 'Maria Alejandra Fernandez de la Vega Montes', username = 'maria.fernandez.montes@department.example.com' WHERE id = 42")->execute();
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => 'Secret', 'anonymous' => 1], 'post', 'site');

        $rows = $this->fetchAll('SELECT userid, name FROM #__kunena_messages WHERE id > 1');

        $this->assertCount(1, $rows, json_encode($this->messages));
        $this->assertSame(0, (int) $rows[0]['userid']);
        $this->assertNotSame('', $rows[0]['name']);
        $this->assertDoesNotMatchRegularExpression('/maria|fernandez/i', $rows[0]['name']);
    }

    /**
     * An older post has the name of its author of that time, which is the name of no account when it was changed since.
     */
    public function testAPostMadeAnonymousDoesNotHaveTheFormerNameOfItsAuthor(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET name = 'Former Name'")->execute();
        $this->edit(1);

        $this->assertNotSame([['name' => 'Former Name']], $this->fetchAll('SELECT name FROM #__kunena_messages'));
    }

    /**
     * The entry of a new post of a moderator and the one of a private part have the user and his IP address.
     */
    public function testTheLogDoesNotNameTheAuthorOfAnAnonymousReply(): void
    {
        // A moderator of the category.
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::AUTHOR, 'category_id' => self::CATEGORY, 'role' => 1]);
        $operations = [];

        foreach ([1, 0] as $anonymous) {
            $this->replace(KunenaLog::class, 'entries', []);
            $this->runTask('post', self::AUTHOR, [
                'catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => "Reply $anonymous", 'message_private' => 'Only for you', 'anonymous' => $anonymous,
            ], 'post', 'site');
            $entries = (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue();
            $names   = array_map(static fn ($entry) => $entry->getData()['operation'], $entries);
            sort($names);
            $operations[$anonymous] = $names;
        }

        $this->assertCount(2, $this->fetchAll('SELECT id FROM #__kunena_private'), json_encode($this->messages));
        $this->assertSame([1 => [], 0 => [KunenaLog::LOG_POST_CREATE, KunenaLog::LOG_PRIVATE_POST_CREATE]], $operations);
    }

    /**
     * A moderator moved the post before that.
     */
    public function testTheEntryOfTheMovedPostDoesNotNameTheAuthor(): void
    {
        $row = static fn (int $id, int $message): array => [
            'id'   => $id, 'type' => KunenaLog::TYPE_MODERATION, 'user_id' => 7, 'category_id' => self::CATEGORY, 'topic_id' => 1, 'target_user' => self::AUTHOR, 'ip' => '',
            'time' => 1000, 'operation' => KunenaLog::LOG_POST_MODERATE,
            'data' => json_encode(['move' => ['id' => 1, 'mesid' => $message, 'mode' => 'selected'], 'target' => ['category_id' => self::CATEGORY]]),
        ];
        $this->insertRow('#__kunena_logs', $row(1, 1));
        $this->insertRow('#__kunena_logs', $row(2, 12));
        $this->edit(1);

        $this->assertSame([1 => 0, 2 => self::AUTHOR], array_map(intval(...), $this->column('#__kunena_logs', 'target_user')));
    }

    /**
     * The entries of before the post was anonymous: they named its author, with his IP address.
     */
    public function testTheEarlierEntriesDoNotNameTheAuthor(): void
    {
        $this->getDBDriver()->setQuery("INSERT INTO #__kunena_logs (id, type, user_id, target_user, ip, operation, data) VALUES
            (1, 2, 42, 0, '192.0.2.1', 'LOG_POST_EDIT', '{\"mesid\":1,\"reason\":\"\"}'), (2, 2, 42, 0, '192.0.2.1', 'LOG_POST_EDIT', '{\"mesid\":12}'),
            (3, 1, 7, 42, '192.0.2.7', 'LOG_POST_EDIT', '{\"mesid\":\"1\"}'), (4, 1, 42, 42, '192.0.2.1', 'LOG_POST_DELETE', '{\"mesid\":1}')")->execute();
        $this->edit(1);

        $rows = $this->fetchAll('SELECT user_id, target_user, ip FROM #__kunena_logs ORDER BY id');
        $this->assertSame(
            [[0, 0, ''], [42, 0, '192.0.2.1'], [7, 0, '192.0.2.7'], [42, 0, '192.0.2.1']],
            array_map(static fn (array $row): array => [(int) $row['user_id'], (int) $row['target_user'], $row['ip']], $rows),
        );
    }
}
