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
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The private part of a post and the drafts, through the tasks of the forms.
 */
final class TopicPrivateDraftTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected array $settings = ['pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0, 'privateMessage' => 1, 'userDeleteMessage' => 2, 'enableDrafts' => 1];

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
        array_map($this->user(...), [10, 20, 21]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->runTask('post', 21, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Start'], 'post', 'site');
        $this->runTask('post', 21, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Question', 'parentid' => 1], 'post', 'site');
    }

    /**
     * The post which is answered goes into the trash: the private text of the draft can be read nowhere.
     */
    public function testThePrivateTextOfADraftWhichCannotBeOpenedIsShown(): void
    {
        $this->runTask('savedraft', 20, ['catid' => 2, 'parentid' => 2, 'subject' => 'Topic', 'message' => 'Public text', 'message_private' => 'A long private text'], 'post', 'site');
        $this->assertSame([['COM_KUNENA_DRAFT_SAVED', 'success']], $this->messages);
        $this->runTask('delete', 10, ['mesid' => 2], 'get', 'site');
        $this->runTask('loaddraft', 20, ['draftid' => 1], 'get', 'site');
        $this->assertSame([['COM_KUNENA_NO_ACCESS', 'error']], $this->messages, 'premise: refused, the topic is open');

        $list = json_encode(KunenaDraftHelper::getAll(20));
        $this->assertStringContainsString('Public text', $list);
        $this->assertStringContainsString('A long private text', $list);
    }
    /**
     * The draft of an edit says that its author removed the poll, and only then.
     */
    public function testTheDraftKnowsThatThePollWasRemoved(): void
    {
        $edit    = ['catid' => 2, 'mesid' => 1, 'subject' => 'Topic', 'message' => 'New text'];
        $removed = function (int $draft): int {
            $this->runTask('loaddraft', 21, ['draftid' => $draft], 'get', 'site');

            return (int) ($this->userState['com_kunena.postfields']['poll_removed'] ?? 0);
        };

        $this->runTask('savedraft', 21, $edit + ['poll_title' => ''], 'post', 'site');
        $this->assertSame(1, $removed(1), json_encode($this->messages));

        $this->runTask('savedraft', 21, ['message' => 'Other text', 'draftid' => 1] + $edit, 'post', 'site');
        $this->assertSame(0, $removed(1), json_encode($this->messages));
    }
    /**
     * The server refuses one file of the private part (its file is gone from the disk): the private text is lost.
     */
    public function testAFileWhichIsGoneDoesNotTakeThePrivateText(): void
    {
        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Answer', 'parentid' => 2], 'post', 'site');
        $this->insertRow('#__kunena_attachments', ['id' => 9, 'mesid' => 3, 'userid' => 20, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 0, 'filetype' => 'application/zip', 'filename' => 'gone.zip', 'filename_real' => 'gone.zip', 'caption' => '']);
        $this->runTask('edit', 20, ['catid' => 2, 'mesid' => 3, 'subject' => 'Topic', 'message' => 'Answer', 'message_private' => 'Secret', 'attachment_private' => ['9'], 'attachments' => [9 => 1], 'attachment' => [9 => 1]], 'post', 'site');

        $this->assertEquals([['body' => 'Secret', 'message_id' => 3]], $this->fetchAll('SELECT p.body, m.message_id FROM #__kunena_private p LEFT JOIN #__kunena_private_post_map m ON m.private_id = p.id'), json_encode($this->messages));
        $this->assertEquals([['user_id' => 20], ['user_id' => 21]], $this->fetchAll('SELECT user_id FROM #__kunena_private_user_map ORDER BY user_id'));
    }
    /**
     * A post with only a private file, as an edit allows it.
     */
    public function testAPostWithOnlyAPrivateFile(): void
    {
        $this->insertRow('#__kunena_attachments', ['id' => 9, 'mesid' => 0, 'userid' => 20, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 0, 'filetype' => 'application/zip', 'filename' => 'p.zip', 'filename_real' => 'p.zip', 'caption' => '']);
        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => '', 'message_private' => '', 'parentid' => 2, 'attachment_private' => ['9'], 'attachments' => [9 => 1], 'attachment' => [9 => 1]], 'post', 'site');
        $this->assertNotContains(['COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE', 'error'], $this->messages);
        $this->assertStringStartsWith('[PRIVATE=20', (string) ($this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 3')[0]['message'] ?? ''), json_encode($this->messages));
    }
    private function onlyFile(int $user = 20): void
    {
        $this->runTask('post', $user, ['catid' => 2, 'subject' => 'Topic', 'message' => '', 'message_private' => '', 'parentid' => 2, 'attachment_private' => ['9'], 'attachments' => [9 => 1], 'attachment' => [9 => 1]], 'post', 'site');
    }

    /**
     * A second click: the first post has taken the file.
     */
    public function testTheSamePostWithAPrivateFileTwice(): void
    {
        $this->insertRow('#__kunena_attachments', ['id' => 9, 'mesid' => 0, 'userid' => 20, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 0, 'filetype' => 'application/zip', 'filename' => 'p.zip', 'filename_real' => 'p.zip', 'caption' => '']);
        $this->onlyFile();
        sleep(1);
        $this->onlyFile();
        $this->assertCount(3, $this->fetchAll('SELECT id FROM #__kunena_messages'));
    }

    /**
     * The clean-up has removed the upload: nothing is left to post.
     */
    public function testAPostWithAPrivateFileWhichIsGone(): void
    {
        $this->onlyFile();
        $this->assertCount(2, $this->fetchAll('SELECT id FROM #__kunena_messages'));
    }

    /**
     * The rule of the links in posts of new users is not about files.
     */
    public function testAPostOfANewUserWithOnlyAPrivateFile(): void
    {
        $this->insertRow('#__kunena_attachments', ['id' => 9, 'mesid' => 0, 'userid' => 20, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 0, 'filetype' => 'application/zip', 'filename' => 'p.zip', 'filename_real' => 'p.zip', 'caption' => '']);
        $this->setting(['newUsersPreventPostUrlImages' => 1, 'minimalUserPostsAddUrlImage' => 10]);
        $this->onlyFile();
        $this->assertCount(3, $this->fetchAll('SELECT id FROM #__kunena_messages'));
    }
    /**
     * The first of two private files is gone from the disk: the second one is private all the same.
     */
    public function testTheFileAfterOneWhichIsGoneIsPrivateToo(): void
    {
        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Answer', 'parentid' => 2], 'post', 'site');
        $folder = 'tmp/kunena_private_' . bin2hex(random_bytes(4));
        $path   = JPATH_ROOT . '/' . $folder;
        mkdir($path, 0777, true);

        try {
            file_put_contents($path . '/good.zip', 'x');

            foreach ([8 => 'gone.zip', 9 => 'good.zip'] as $id => $name) {
                $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => 3, 'userid' => 20, 'hash' => '', 'size' => 1, 'folder' => $folder, 'protected' => 0, 'filetype' => 'application/zip', 'filename' => $name, 'filename_real' => $name, 'caption' => '']);
            }

            $this->runTask('edit', 20, ['catid' => 2, 'mesid' => 3, 'subject' => 'Topic', 'message' => 'Answer', 'message_private' => 'Secret', 'attachment_private' => ['8,9'], 'attachments' => [8 => 1, 9 => 1], 'attachment' => [8 => 1, 9 => 1]], 'post', 'site');
        } finally {
            array_map(unlink(...), glob($path . '/*') ?: []);
            rmdir($path);
        }

        $this->assertSame(KunenaAttachment::PROTECTION_PRIVATE, (int) $this->fetchAll('SELECT protected FROM #__kunena_attachments WHERE id = 9')[0]['protected'], json_encode($this->messages));
    }

    private function privateParts(): array
    {
        return $this->fetchAll('SELECT p.body, m.message_id, GROUP_CONCAT(u.user_id ORDER BY u.user_id) AS readers FROM #__kunena_private p'
            . ' LEFT JOIN #__kunena_private_post_map m ON m.private_id = p.id LEFT JOIN #__kunena_private_user_map u ON u.private_id = p.id GROUP BY p.id, m.message_id');
    }

    /**
     * The request is stopped, or a query fails, after the reply was saved and before its private part: sent again it was a double post, and the
     * private text was lost.
     */
    #[TestWith(['/INSERT INTO `#__kunena_private`/', 1])]
    #[TestWith(['/INSERT INTO `#__kunena_private_post_map`/', 1])]
    #[TestWith(['/INSERT INTO `#__kunena_private_user_map`/', 1])]
    #[TestWith(['/INSERT INTO `#__kunena_private`/', 1000000])]
    public function testThePrivateTextIsAddedWhenTheReplyIsSentAgain(string $query, int $times): void
    {
        $driver          = FailingQueryDriver::install($this->getDBDriver());
        $reply           = ['catid' => 2, 'subject' => 'Topic', 'message' => 'Answer', 'message_private' => 'Secret', 'parentid' => 2];
        $driver->pattern = $query;
        $driver->times   = $times;
        $this->runTask('post', 20, $reply, 'post', 'site');
        $this->assertGreaterThan(0, $driver->seen);
        $this->assertSame([], $this->privateParts());
        $this->assertContains('error', array_column($this->messages, 1));
        $this->assertSame('Secret', $this->userState['com_kunena.postfields']['private'] ?? null, 'The form comes back with the private text.');

        $driver->pattern = '';
        $this->messages  = [];
        $this->runTask('post', 20, $reply, 'post', 'site');
        $this->assertEquals([['body' => 'Secret', 'message_id' => 3, 'readers' => '20,21']], $this->privateParts(), json_encode($this->messages));
        $this->assertCount(3, $this->fetchAll('SELECT id FROM #__kunena_messages'));
        $this->assertNotContains('error', array_column($this->messages, 1), json_encode($this->messages));

        // Once more: now it is a double post.
        $this->messages = [];
        $this->runTask('post', 20, $reply, 'post', 'site');
        $this->assertCount(1, $this->privateParts());
        $this->assertContains(['COM_KUNENA_POST_DUPLICATE_IGNORED', 'error'], $this->messages);
    }

    /**
     * The same public text to somebody else, with a private part: the private text was added to the first reply, whose receiver read it.
     */
    #[TestWith([20, 0])]
    #[TestWith([20, 120])]
    #[TestWith([10, 0])]
    public function testThePrivateTextOfAnotherReplyIsNotAddedToTheFirst(int $user, int $secondsAgo): void
    {
        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Question too', 'parentid' => 1], 'post', 'site');
        $this->runTask('post', $user, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Done', 'parentid' => 3], 'post', 'site');
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET time = time - ' . $secondsAgo . ' WHERE id = 4')->execute();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET last_post_time = last_post_time - ' . $secondsAgo)->execute();
        $this->runTask('post', $user, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Done', 'message_private' => 'For 21 only', 'parentid' => 2], 'post', 'site');

        $this->assertNotContains(4, array_map(intval(...), array_column($this->privateParts(), 'message_id')), json_encode($this->messages));

        if ($user === 10) {
            // The save looks for no double post of a moderator.
            $this->assertEquals([['body' => 'For 21 only', 'message_id' => 5, 'readers' => '10,21']], $this->privateParts(), json_encode($this->messages));

            return;
        }

        $this->assertContains(['COM_KUNENA_POST_DUPLICATE_IGNORED', 'error'], $this->messages);
        $this->assertSame('For 21 only', $this->userState['com_kunena.postfields']['private'] ?? null, 'The form comes back with the private text.');
    }

    /**
     * Stopped before the topic has its new last post: the check of the save finds the double post.
     */
    public function testThePrivateTextIsAddedToAPostWhichItsTopicDoesNotKnow(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 3, 'parent' => 2, 'thread' => 1, 'catid' => 2, 'userid' => 20, 'name' => 'N', 'subject' => 'Topic', 'ip' => '', 'time' => time() - 5, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 3, 'message' => 'Answer']);
        $this->setting(['ipTracking' => 0]);

        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Answer', 'message_private' => 'Secret', 'parentid' => 2], 'post', 'site');

        $this->assertEquals([['body' => 'Secret', 'message_id' => 3, 'readers' => '20,21']], $this->privateParts(), json_encode($this->messages));
        $this->assertCount(3, $this->fetchAll('SELECT id FROM #__kunena_messages'));
    }

    /**
     * An edit whose read of the private part fails: a second private part was made, and the old text stayed beside it.
     */
    public function testAnEditMakesNoSecondPrivatePart(): void
    {
        $this->runTask('post', 20, ['catid' => 2, 'subject' => 'Topic', 'message' => 'Answer', 'message_private' => 'Secret', 'parentid' => 2], 'post', 'site');
        $edit            = ['catid' => 2, 'mesid' => 3, 'subject' => 'Topic', 'message' => 'Answer 2', 'message_private' => 'New secret'];
        $driver          = FailingQueryDriver::install($this->getDBDriver());
        $driver->pattern = '/SELECT .*kunena_private_post_map AS pm/s';
        $this->runTask('edit', 20, $edit, 'post', 'site');
        $this->assertGreaterThan(0, $driver->seen);
        $this->assertCount(1, $this->privateParts());

        $driver->pattern = '';
        $this->runTask('edit', 20, $edit, 'post', 'site');
        $this->assertSame(['New secret'], array_column($this->privateParts(), 'body'), json_encode($this->messages));
    }
}
