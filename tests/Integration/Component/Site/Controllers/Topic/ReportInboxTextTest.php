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

namespace Kunena\Tests\Integration\Component\Site\Controllers\Topic;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\KunenaPrivateInbox;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A report which only the inbox takes (the e-mail of the reports is off by default): the moderator reads what the member wrote. The inbox said only that a
 * post was reported, the member read that his report was sent, and his text was nowhere.
 */
final class ReportInboxTextTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = \dirname(__DIR__, 6) . '/src/plugins/plg_kunena_inbox';

        foreach (['InboxAttachments', 'InboxHelper', 'KunenaPrivateInbox'] as $class) {
            require_once $plugin . "/src/Helper/$class.php";
        }

        foreach (array_filter(array_map(trim(...), explode(';', (string) file_get_contents($plugin . '/sql/install.mysql.utf8.sql')))) as $sql) {
            $this->getDBDriver()->setQuery($sql)->execute();
        }

        // 20 reports the post of 21, 22 is the moderator.
        foreach ([20, 21, 22] as $id) {
            $this->user($id);
        }

        $this->insertRow('#__kunena_user_categories', ['user_id' => 22, 'category_id' => self::CATEGORY, 'role' => 1]);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic 1', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 21, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => 21,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 21, 'name' => 'x', 'subject' => 'Topic 1', 'hold' => 0, 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $this->createStub(KunenaTemplate::class)]);
        $this->setting(['floodProtection' => 0]);
        $this->replace(KunenaPrivate::class, 'instance', new KunenaPrivateInbox(new Registry()));
    }

    protected function tearDown(): void
    {
        foreach (['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'] as $table) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
        }

        parent::tearDown();
    }

    private function report(string $reason, string $text): void
    {
        $this->runTask('report', 20, ['id' => 1, 'mesid' => 1, 'catid' => self::CATEGORY, 'reason' => $reason, 'text' => $text], 'post', 'site');
        $this->assertOnlyMessage('COM_KUNENA_REPORT_SUCCESS', 'success');
    }

    public function testTheModeratorReadsWhatTheMemberWrote(): void
    {
        $this->report('Spam', 'Look at the <b>link</b>');

        $this->assertSame(['22'], array_map(strval(...), array_column($this->fetchAll('SELECT user_id FROM #__kunena_inbox'), 'user_id')));
        $this->assertSame(["Spam\nLook at the <b>link</b>"], array_column(InboxHelper::getList(22, 'all', 0, 20)[1], 'report'));
    }

    /**
     * "Treat as System Email" is about the e-mails: the only moderator gets no system e-mails, and the report reached nobody.
     */
    public function testAModeratorWithoutSystemEmailsReadsTheReport(): void
    {
        $this->setting(['floodProtection' => 0, 'useSystemEmails' => 1]);
        $column = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');
        $added  = !\in_array('sendEmail', $column, true);

        if ($added) {
            $this->getDBDriver()->setQuery('ALTER TABLE #__users ADD sendEmail tinyint NOT NULL DEFAULT 0')->execute();
        }

        try {
            $this->report('Spam', 'Look');
        } finally {
            if ($added) {
                $this->getDBDriver()->setQuery('ALTER TABLE #__users DROP sendEmail')->execute();
            }
        }

        $this->assertSame(['22'], array_map(strval(...), array_column($this->fetchAll('SELECT user_id FROM #__kunena_inbox'), 'user_id')));
    }

    public function testASecondReportBeforeTheFirstIsReadIsAddedToIt(): void
    {
        $this->report('Spam', 'One');
        $this->report('Spam', 'One');
        $this->report('Insult', 'Two');

        $this->assertSame(["Spam\nOne\n\nInsult\nTwo"], array_column($this->fetchAll('SELECT body FROM #__kunena_inbox'), 'body'));
    }

    public function testAnotherNotificationOfTheMemberDoesNotTakeThePlaceOfTheReport(): void
    {
        // Not with insertRow(): it empties the table before the next test, and the table is gone then.
        $this->getDBDriver()->setQuery("INSERT INTO #__kunena_inbox (user_id, sender_id, type, subject, body, topic_id, message_id, created_time) VALUES (22, 20, 'mention', 'Topic 1', '', 1, 1, 1000)")->execute();
        $this->report('Spam', 'One');

        $this->assertSame(['mention', 'report'], array_column($this->fetchAll('SELECT type FROM #__kunena_inbox ORDER BY id'), 'type'));
    }
    /**
     * The block of the inbox "gives no notifications of mentions", for an anonymous post of the blocked member too.
     */
    #[DataProvider('posts')]
    public function testABlockedMemberDoesNotMention(bool $anonymous): void
    {
        $this->setting(['mentionEmail' => 0]);
        $this->runTask('bookmark', 21, ['mesid' => 99], 'get', 'site');
        $message          = KunenaMessageHelper::get(1);
        $message->message = 'Hello [mention userid=20]user20[/mention] and [mention userid=22]user22[/mention]';
        InboxHelper::block(20, 21);

        if ($anonymous) {
            $message->makeAnonymous();
        }

        $message->sendMentionNotifications('', false);

        $this->assertSame([22], array_map(intval(...), array_column($this->fetchAll('SELECT user_id FROM #__kunena_inbox'), 'user_id')));
    }

    public static function posts(): array
    {
        return ['with his name' => [false], 'anonymous' => [true]];
    }
}
