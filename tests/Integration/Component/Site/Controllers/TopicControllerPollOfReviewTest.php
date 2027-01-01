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
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The poll which is sent with an edit of the first post is saved, also when the edit takes the post out of the topic (it waits for its
 * approval again) or away from its author (made anonymous): the right to it was asked after the save.
 */
final class TopicControllerPollOfReviewTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0, 'pollEnabled' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
    }

    private function topic(): void
    {
        $this->user(self::AUTHOR);
        $this->user(43);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 2, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR, 'last_post_id' => 2, 'last_post_time' => 1100, 'last_post_userid' => 43,
        ]);

        foreach ([1 => self::AUTHOR, 2 => 43] as $id => $userid) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => "Name $userid", 'subject' => 'Topic', 'ip' => '', 'time' => 900 + 100 * $id, 'hold' => 0, 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }

        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 1, 'owner' => 1]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 43, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 2, 'owner' => 0]);
    }

    /**
     * The titles of the polls after the edit of a post.
     */
    private function edit(string $category, array $request): array
    {
        $this->topic();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowPolls = 1, ' . $category . ' WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('edit', self::AUTHOR, $request + ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed text', 'poll_title' => 'Which?', 'polloptionsID' => ['new1' => 'One', 'new2' => 'Two']], 'post', 'site');

        return array_column($this->fetchAll('SELECT p.title FROM #__kunena_polls AS p INNER JOIN #__kunena_topics AS t ON t.poll_id = p.id'), 'title');
    }

    public function testAFirstPostWhichWaitsForItsApprovalAgainKeepsThePoll(): void
    {
        $this->assertSame(['Which?'], $this->edit('review = 1', []), json_encode($this->messages));
        $this->assertSame([1 => 1, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')));
    }

    public function testAFirstPostWhichIsMadeAnonymousKeepsThePoll(): void
    {
        // On a site without the plugin of the inbox: its missing table ended the save.
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__kunena_inbox')->execute();
        $this->assertSame(['Which?'], $this->edit('allowAnonymous = 1', ['anonymous' => 1]), json_encode($this->messages));
    }

    public function testAnAnonymousNewTopicHasItsPoll(): void
    {
        $this->user(self::AUTHOR);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowPolls = 1, allowAnonymous = 1 WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'subject' => 'Topic', 'message' => 'A text', 'anonymous' => 1, 'poll_title' => 'Which?', 'polloptionsID' => ['new1' => 'One', 'new2' => 'Two']], 'post', 'site');

        $this->assertSame([['userid' => '0', 'title' => 'Which?']], array_map(
            static fn (array $row): array => array_map(strval(...), $row),
            $this->fetchAll('SELECT m.userid, p.title FROM #__kunena_messages AS m LEFT JOIN #__kunena_topics AS t ON t.id = m.thread LEFT JOIN #__kunena_polls AS p ON p.id = t.poll_id'),
        ), json_encode($this->messages));
    }

    /**
     * The form offers a guest the poll in a category with polls, and the topic was posted without it ("not a moderator").
     */
    public function testTheNewTopicOfAGuestHasItsPoll(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowPolls = 1 WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('post', 0, ['catid' => self::CATEGORY, 'authorname' => 'Visitor', 'subject' => 'Topic', 'message' => 'A text', 'poll_title' => 'Which?', 'polloptionsID' => ['new1' => 'One', 'new2' => 'Two']], 'post', 'site');

        $this->assertSame(['Which?'], array_column($this->fetchAll('SELECT p.title FROM #__kunena_polls AS p INNER JOIN #__kunena_topics AS t ON t.poll_id = p.id'), 'title'), json_encode($this->messages));
    }

    public function testAReplyHasNoPoll(): void
    {
        $this->topic();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowPolls = 1 WHERE id = ' . self::CATEGORY)->execute();
        $this->runTask('edit', 43, ['mesid' => 2, 'subject' => 'Topic', 'message' => 'Changed text', 'poll_title' => 'Which?', 'polloptionsID' => ['new1' => 'One']], 'post', 'site');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_polls'));
    }

    /**
     * The poll is public with its post: a topic with a reply stays public while its first post waits, and showed the new poll to everybody.
     */
    public function testThePollOfAWaitingFirstPostIsForItsAuthorOnly(): void
    {
        $this->assertSame(['Which?'], $this->edit('review = 1', []), json_encode($this->messages));

        $sees = function (int $userid): bool {
            // The topic remembers what a user may do.
            $this->replace(KunenaTopicHelper::class, '_instances', []);

            return KunenaTopicHelper::get(1)->isAuthorised('poll.read', KunenaUserHelper::get($userid));
        };

        $this->assertSame([true, false], [$sees(self::AUTHOR), $sees(43)]);

        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 0')->execute();
        $this->assertTrue($sees(43), 'The post is approved.');
    }

    /**
     * A poll with the title "0" was not made, and a poll which got it was deleted with its votes.
     */
    public function testATitleZeroIsATitle(): void
    {
        $this->assertSame(['0'], $this->edit('review = 0', ['poll_title' => '0']), json_encode($this->messages));
    }
    /**
     * A title of spaces with the options of the poll deleted the poll with its votes; without options it is the button "Remove poll".
     */
    public function testATitleOfSpacesKeepsThePoll(): void
    {
        $this->assertSame(['Which?'], $this->edit('review = 0', []), json_encode($this->messages));
        $this->runTask('edit', self::AUTHOR, ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed text', 'poll_title' => '   ', 'polloptionsID' => ['new1' => 'One', 'new2' => 'Two']], 'post', 'site');
        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_polls'), json_encode($this->messages));

        $this->runTask('edit', self::AUTHOR, ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed text', 'poll_title' => ''], 'post', 'site');
        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_polls'), json_encode($this->messages));
    }
    /**
     * "Save draft" on the edit of a first post, refused (the user has the most drafts already, or here: no text): the form came back with an empty poll title, which
     * is a poll that was removed. The next save deleted the poll with its votes, which nobody had touched.
     */
    public function testARefusedDraftDoesNotRemoveThePoll(): void
    {
        KunenaConfig::getInstance()->enableDrafts = 1;
        $this->topic();
        $request = ['catid' => self::CATEGORY, 'mesid' => 1, 'subject' => '', 'message' => ' ', 'savedraft' => 1];

        $this->runTask('edit', self::AUTHOR, $request, 'post', 'site');
        $this->assertNull($this->userState['com_kunena.postfields']['poll_title'], json_encode($this->messages));

        // The poll which was removed in the form stays removed.
        $this->runTask('edit', self::AUTHOR, $request + ['poll_title' => ''], 'post', 'site');
        $this->assertSame('', $this->userState['com_kunena.postfields']['poll_title']);
    }
}
