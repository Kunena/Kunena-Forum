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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The private part of a post and the drafts, through the tasks of the forms.
 */
class TopicPrivateDraftTest extends ControllerTestCase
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
}
