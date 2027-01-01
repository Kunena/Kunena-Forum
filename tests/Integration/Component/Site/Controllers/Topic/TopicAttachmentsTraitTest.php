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

use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\TaskEnded;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

require_once __DIR__ . '/endOfRequest.php';

/**
 * The tasks of the scripts with the files of the posting form (TopicAttachmentsTrait), in the database: a user changes and removes
 * their own files only, those of a post only while they may edit it, and a moderator those of the own categories.
 *
 * No file of the tests is on the disk (FOLDER is not there): the delete of a file there would be one of the site.
 */
final class TopicAttachmentsTraitTest extends ControllerTestCase
{
    private const string FOLDER = 'media/kunena/attachments/no-folder-of-the-tests';

    private const int AUTHOR = 20;

    private const int MEMBER = 21;

    /**
     * Moderates CATEGORY.
     */
    private const int MODERATOR = 11;

    /**
     * Moderates OTHER_CATEGORY only.
     */
    private const int OTHER_MODERATOR = 12;

    /**
     * A banned user with an own upload.
     */
    private const int BANNED = 22;

    /**
     * Two files of the post of the author, one of the member's post in the same topic.
     */
    private const int IN_POST = 1;

    private const int IN_POST_TOO = 2;

    private const int OF_MEMBER = 3;

    /**
     * Uploads which wait for a message: two of the author, one of the member, of the banned user and of a guest.
     */
    private const int PENDING = 4;

    private const int PENDING_TOO = 5;

    private const int PENDING_OF_MEMBER = 6;

    private const int PENDING_OF_BANNED = 7;

    private const int PENDING_OF_GUEST = 8;

    private string $controllerClass = TopicController::class;

    protected function controller(): string
    {
        return $this->controllerClass;
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::AUTHOR, self::MEMBER, self::MODERATOR, self::OTHER_MODERATOR] as $id) {
            $this->user($id);
        }

        $this->user(self::BANNED, ['banned' => '9999-12-31 23:59:59']);

        foreach ([[self::MODERATOR, self::CATEGORY], [self::OTHER_MODERATOR, self::OTHER_CATEGORY]] as [$userid, $category]) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => $userid, 'category_id' => $category, 'role' => 1, 'params' => '']);
        }

        $now = time();
        $this->insertRow('#__kunena_topics', [
            'id'                => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'posts' => 2, 'attachments' => 3, 'first_post_id' => 1, 'first_post_time' => $now,
            'first_post_userid' => self::AUTHOR, 'last_post_id' => 2, 'last_post_time' => $now, 'last_post_userid' => self::MEMBER, 'language' => '*',
        ]);

        foreach ([1 => self::AUTHOR, 2 => self::MEMBER] as $id => $userid) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => "Name $userid", 'subject' => 'Topic', 'time' => $now, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $files = [
            self::IN_POST     => [1, self::AUTHOR], self::IN_POST_TOO => [1, self::AUTHOR], self::OF_MEMBER => [2, self::MEMBER], self::PENDING => [0, self::AUTHOR],
            self::PENDING_TOO => [0, self::AUTHOR], self::PENDING_OF_MEMBER => [0, self::MEMBER], self::PENDING_OF_BANNED => [0, self::BANNED], self::PENDING_OF_GUEST => [0, 0],
        ];

        foreach ($files as $id => [$message, $userid]) {
            $this->insertRow('#__kunena_attachments', [
                'id'       => $id, 'mesid' => $message, 'userid' => $userid, 'folder' => self::FOLDER, 'filename' => "$id.txt", 'filename_real' => "$id.txt",
                'filetype' => 'text/plain', 'size' => 2048, 'hash' => '', 'caption' => '', 'inline' => 0, 'protected' => 0,
            ]);
        }
    }

    /**
     * Run a task: its answer, or the code of the error with which it refused.
     */
    private function task(string $task, int $userid, array $request, string $token = 'post'): array|int
    {
        ob_start();

        try {
            $this->runTask($task, $userid, $request + ['format' => 'json'], $token, 'site');

            return [];
        } catch (TaskEnded) {
            return json_decode((string) ob_get_contents(), true, 512, JSON_THROW_ON_ERROR);
        } catch (RuntimeException $e) {
            return $e->getCode() ?: throw $e;
        } finally {
            ob_end_clean();
        }
    }

    private function files(): array
    {
        return $this->fetchAll('SELECT * FROM #__kunena_attachments ORDER BY id');
    }

    /**
     * The numbers of the files which are left.
     */
    private function left(): array
    {
        return array_keys($this->column('#__kunena_attachments', 'userid'));
    }

    private function update(string $query): void
    {
        $this->getDBDriver()->setQuery($query)->execute();
    }

    /**
     * Each task with a request which the author may do.
     */
    private static function requests(): array
    {
        return [
            'setinline'                => ['files_id' => '[1]'],
            'removeinlineonattachment' => ['file_id' => self::IN_POST],
            'removeattachments'        => ['files_id_delete' => self::IN_POST],
            'removependingattachments' => ['ids' => [self::PENDING]],
            'loadattachments'          => ['mes_id' => 1],
            'setprivate'               => ['files_id' => '[4]'],
        ];
    }

    public function testNoTaskRunsWithoutTheTokenOfTheForm(): void
    {
        $this->update('UPDATE #__kunena_attachments SET `inline` = 1 WHERE id = 2');
        $before = $this->files();

        foreach (self::requests() as $task => $request) {
            foreach (['', 'wrong'] as $token) {
                $this->assertSame(403, $this->task($task, self::AUTHOR, $request, $token), "$task, token: $token");
                $this->assertSame($before, $this->files(), "$task, token: $token");
            }
        }
    }

    /**
     * Who may not change or remove the files of a post of another user.
     */
    public static function strangers(): array
    {
        return ['a guest' => [0], 'another member' => [self::MEMBER], 'a moderator of another category' => [self::OTHER_MODERATOR], 'a banned user' => [self::BANNED]];
    }

    #[DataProvider('strangers')]
    public function testTheFilesOfAnotherUserStayAsTheyAre(int $userid): void
    {
        $before = $this->files();

        // The file of the post, and the upload which waits for a message.
        foreach ([self::IN_POST, self::PENDING] as $id) {
            $this->assertSame(403, $this->task('setinline', $userid, ['files_id' => "[$id]"]));
            $this->assertSame(403, $this->task('removeinlineonattachment', $userid, ['file_id' => $id]));
            $this->assertSame(403, $this->task('removeattachments', $userid, ['files_id_delete' => $id]));
            $this->assertSame(['removed' => 0], $this->task('removependingattachments', $userid, ['ids' => [$id]]));
            $this->assertSame($before, $this->files());
        }
    }

    public function testAnUnknownFileChangesNothing(): void
    {
        $before = $this->files();

        foreach ([0, 99999999] as $id) {
            $this->assertSame(403, $this->task('removeinlineonattachment', self::AUTHOR, ['file_id' => $id]));
            $this->assertSame(403, $this->task('removeattachments', self::AUTHOR, ['files_id_delete' => $id]));
            $this->assertSame(['removed' => 0], $this->task('removependingattachments', self::AUTHOR, ['ids' => [$id]]));
            $this->task('setinline', self::AUTHOR, ['files_id' => "[$id]"]);
            $this->task('setprivate', self::AUTHOR, ['files_id' => "[$id]"]);
        }

        // No list.
        foreach (['setinline', 'setprivate'] as $task) {
            $this->assertSame(400, $this->task($task, self::AUTHOR, ['files_id' => 'x']));
            $this->task($task, self::AUTHOR, ['files_id' => '[]']);
        }

        $this->assertSame(['removed' => 0], $this->task('removependingattachments', self::AUTHOR, []));
        $this->assertSame($before, $this->files());
    }

    public function testOnlyTheChosenFilesAreShownInTheText(): void
    {
        // A file is saved only when it is on the disk: one of Joomla itself, which is only read (no folder of the attachments).
        $this->update("UPDATE #__kunena_attachments SET folder = 'includes', filename = 'app.php'");

        // The editor sends a number, or a list with the number first.
        $this->assertSame(['result' => true, 'value' => '1'], $this->task('setinline', self::AUTHOR, ['files_id' => '[1, [4]]']));
        $this->assertSame([1 => 1, 2 => 0, 3 => 0, 4 => 1, 5 => 0, 6 => 0, 7 => 0, 8 => 0], $this->column('#__kunena_attachments', '`inline`'));

        $answer = $this->task('removeinlineonattachment', self::AUTHOR, ['file_id' => self::IN_POST, 'editor_text' => 'a[attachment=1]1.txt[/attachment]b[attachment=4]4.txt[/attachment]'], 'get');

        $this->assertSame(['text_prepared' => 'ab[attachment=4]4.txt[/attachment]'], $answer);
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 1, 5 => 0, 6 => 0, 7 => 0, 8 => 0], $this->column('#__kunena_attachments', '`inline`'));
    }

    /**
     * One file of another user in the list: the own ones of the list are not changed either.
     */
    public function testAListWithAFileOfAnotherUserChangesNone(): void
    {
        $before = $this->files();

        $this->assertSame(403, $this->task('setinline', self::AUTHOR, ['files_id' => '[1, 2, 3]']));
        $this->assertSame($before, $this->files());
    }

    /**
     * Only a file of a private message becomes private, for who may read that message.
     */
    public function testTheFileOfAnotherUserDoesNotBecomePrivate(): void
    {
        $before = $this->files();

        $this->assertSame(401, $this->task('setprivate', 0, ['files_id' => '[1, 8]']));
        $this->assertSame([], $this->task('setprivate', self::MEMBER, ['files_id' => '[1, 4]']));
        $this->assertSame($before, $this->files());
    }

    public function testOnlyTheChosenFileIsRemovedAndTheTopicCountsIt(): void
    {
        $this->assertTrue($this->task('removeattachments', self::AUTHOR, ['files_id_delete' => self::IN_POST])['result']);
        $this->assertSame([2, 3, 4, 5, 6, 7, 8], $this->left());
        $this->assertSame([1 => 2], $this->column('#__kunena_topics', 'attachments'));

        // An upload without a message is in no count.
        $this->assertTrue($this->task('removeattachments', self::AUTHOR, ['files_id_delete' => self::PENDING])['result']);
        $this->assertSame([2, 3, 5, 6, 7, 8], $this->left());
        $this->assertSame([1 => 2], $this->column('#__kunena_topics', 'attachments'));

        $this->assertTrue($this->task('removeattachments', self::MODERATOR, ['files_id_delete' => self::OF_MEMBER])['result']);
        $this->assertSame([2, 5, 6, 7, 8], $this->left());
        $this->assertSame([1 => 1], $this->column('#__kunena_topics', 'attachments'));
    }

    public static function closedPosts(): array
    {
        return [
            'a locked topic'      => ['UPDATE #__kunena_topics SET locked = 1'],
            'a locked category'   => ['UPDATE #__kunena_categories SET locked = 1 WHERE id = ' . self::CATEGORY],
            'a deleted post'      => ['UPDATE #__kunena_messages SET hold = ' . KunenaForum::DELETED . ' WHERE id = 1'],
            'after the edit time' => ['UPDATE #__kunena_messages SET time = 1000', ['userEditTime' => 60, 'userEditTimeGrace' => 0]],
        ];
    }

    /**
     * The author may not edit the post any more: its files stay as they are. An upload which waits has no post.
     */
    #[DataProvider('closedPosts')]
    public function testTheFilesOfAPostWhichIsClosedStay(string $query, array $settings = []): void
    {
        $this->setting($settings);
        $this->update($query);
        $before = $this->files();

        $this->assertSame(403, $this->task('setinline', self::AUTHOR, ['files_id' => '[1]']));
        $this->assertSame(403, $this->task('removeinlineonattachment', self::AUTHOR, ['file_id' => self::IN_POST]));
        $this->assertSame(403, $this->task('removeattachments', self::AUTHOR, ['files_id_delete' => self::IN_POST]));
        $this->assertSame($before, $this->files());

        $this->assertTrue($this->task('removeattachments', self::AUTHOR, ['files_id_delete' => self::PENDING])['result']);
        $this->assertSame([1, 2, 3, 5, 6, 7, 8], $this->left());
    }

    /**
     * The form which is cancelled names the files: only the own uploads of them which wait for a message go, a file of a post stays
     * (also for a moderator), and the own ones which are not named stay (another form).
     */
    public function testACancelledFormRemovesTheOwnPendingUploadsOnly(): void
    {
        $all = ['ids' => [self::IN_POST, self::OF_MEMBER, self::PENDING, self::PENDING, self::PENDING_OF_MEMBER, self::PENDING_OF_BANNED, self::PENDING_OF_GUEST, 'x', -5]];

        foreach ([0, self::BANNED, self::MODERATOR] as $userid) {
            $this->assertSame(['removed' => 0], $this->task('removependingattachments', $userid, $all));
            $this->assertCount(8, $this->left());
        }

        $this->assertSame(['removed' => 1], $this->task('removependingattachments', self::AUTHOR, $all));
        $this->assertSame([1, 2, 3, 5, 6, 7, 8], $this->left());
    }

    public function testTheListHasTheFilesOfTheChosenPostForItsReadersOnly(): void
    {
        $this->assertSame([1, 2], array_column($this->task('loadattachments', self::MEMBER, ['mes_id' => 1])['files'], 'id'));

        $this->assertSame(403, $this->task('loadattachments', self::MEMBER, ['mes_id' => 0]));
        $this->assertSame(403, $this->task('loadattachments', self::MEMBER, ['mes_id' => 99999999]));

        $this->update('UPDATE #__kunena_messages SET hold = ' . KunenaForum::DELETED . ' WHERE id = 1');
        $this->assertSame(403, $this->task('loadattachments', self::MEMBER, ['mes_id' => 1]));
    }

    /**
     * The steps of the upload and of the post which are no task of their own, as tasks.
     */
    private function steps(): void
    {
        $this->controllerClass = (new class () extends TopicController {
            public function __construct($config = [])
            {
                if ($config) {
                    parent::__construct($config);
                }
            }

            public function pendinglimit(): void
            {
                $this->checkPendingLimit();
            }

            public function orphans(): void
            {
                $this->removeOrphanedAttachments();
            }
        })::class;
    }

    /**
     * The limit is twice the files of a message, of the own uploads which wait: those of a post and of the others do not count.
     */
    public function testTheUploadsWhichWaitHaveALimitOfEachUser(): void
    {
        $this->steps();
        $this->setting(['attachmentLimit' => 1]);

        $this->assertSame(400, $this->task('pendinglimit', self::AUTHOR, []));
        $this->assertSame([], $this->task('pendinglimit', self::MEMBER, []));
        $this->assertSame([], $this->task('pendinglimit', 0, []));

        $this->setting(['attachmentLimit' => 2]);
        $this->assertSame([], $this->task('pendinglimit', self::AUTHOR, []));
    }

    /**
     * After a post the leftovers of its author go: a row without its file. Those of the others and of the guests stay.
     */
    public function testAPostRemovesTheLeftoversOfItsAuthorOnly(): void
    {
        $this->steps();

        $this->task('orphans', 0, []);
        $this->assertCount(8, $this->left());

        $this->task('orphans', self::AUTHOR, []);
        $this->assertSame([1, 2, 3, 6, 7, 8], $this->left());
    }

    /**
     * A draft keeps the uploads of its form, also one which is not inserted in the text, and they stay as long as the draft is there: the
     * draft did not have them (the post was sent without its files), and the clean-ups deleted them.
     */
    public function testTheUploadsOfADraftStay(): void
    {
        $this->update('DELETE FROM #__kunena_drafts');
        $this->setting(['enableDrafts' => 1]);
        $this->runTask('savedraft', self::AUTHOR, [
            'parentid'    => 1, 'message' => 'My reply [attachment=5]5.txt[/attachment]', 'subject' => 'Topic',
            'attachments' => [self::PENDING => '1'], 'attachment' => [self::PENDING => '1'],
        ], 'post', 'site');

        $this->assertSame([['COM_KUNENA_DRAFT_SAVED', 'success']], $this->messages);
        $draft = (int) $this->fetchAll('SELECT id FROM #__kunena_drafts')[0]['id'];

        $this->assertSame([self::PENDING], KunenaDraftHelper::getFormFields($draft, self::AUTHOR)['files'] ?? null);

        // Cancel in the form of the draft, and the clean-up after another post.
        $this->assertSame(['removed' => 0], $this->task('removependingattachments', self::AUTHOR, ['ids' => [self::PENDING, self::PENDING_TOO]]));
        $this->steps();
        $this->task('orphans', self::AUTHOR, []);
        $this->assertCount(8, $this->left());

        // Without the draft they are leftovers again.
        $this->update('DELETE FROM #__kunena_drafts');
        $this->task('orphans', self::AUTHOR, []);
        $this->assertSame([1, 2, 3, 6, 7, 8], $this->left());
    }

    /**
     * A reply with only a private text can be sent, so it can be a draft too: it was refused as empty.
     */
    public function testADraftWithOnlyAPrivateTextIsNotEmpty(): void
    {
        $this->update('DELETE FROM #__kunena_drafts');
        $this->setting(['enableDrafts' => 1]);
        $this->runTask('savedraft', self::AUTHOR, ['parentid' => 1, 'subject' => '', 'message' => '', 'message_private' => 'For the moderators'], 'post', 'site');

        $this->assertSame([['COM_KUNENA_DRAFT_SAVED', 'success']], $this->messages);
        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_drafts'));
    }

    /**
     * A file which is marked private stays so in a draft: it came back as a normal file, and everybody could read it after the post.
     */
    public function testAPrivateFileOfADraftStaysPrivate(): void
    {
        $this->update('DELETE FROM #__kunena_drafts');
        $this->setting(['enableDrafts' => 1]);
        $this->runTask('savedraft', self::AUTHOR, [
            'parentid'    => 1, 'message' => 'My reply', 'subject' => 'Topic', 'attachment_private' => self::PENDING . ',999',
            'attachments' => [self::PENDING => '1', self::PENDING_TOO => '1'], 'attachment' => [self::PENDING => '1', self::PENDING_TOO => '1'],
        ], 'post', 'site');

        $fields = KunenaDraftHelper::getFormFields((int) $this->fetchAll('SELECT id FROM #__kunena_drafts')[0]['id'], self::AUTHOR);
        $files  = KunenaPendingAttachment::getFormFiles($fields['files'], $fields['private_files'] ?? []);

        $this->assertSame([self::PENDING => 32, self::PENDING_TOO => 0], array_map(intval(...), array_column($files, 'protected', 'id')));
    }

    /**
     * "Insert all" in a post with a file which a moderator added: all the files are marked, else they are shown in the text and once more
     * under the post.
     */
    public function testTheAuthorInsertsAllTheFilesOfThePost(): void
    {
        // A file which is on the disk, as in testOnlyTheChosenFilesAreShownInTheText().
        $this->update("UPDATE #__kunena_attachments SET folder = 'includes', filename = 'app.php'");
        $this->update('UPDATE #__kunena_attachments SET userid = ' . self::MODERATOR . ' WHERE id = ' . self::IN_POST);

        $this->assertIsArray($this->task('setinline', self::AUTHOR, ['files_id' => '[1,2]']));

        $inline = array_map(intval(...), $this->column('#__kunena_attachments', 'inline'));
        $this->assertSame([1, 1, 0], [$inline[self::IN_POST], $inline[self::IN_POST_TOO], $inline[self::OF_MEMBER]]);
    }

    /**
     * A private file of another uploader stays as it is.
     */
    public function testAPrivateFileOfAnotherUploaderIsNotMarked(): void
    {
        $this->update('UPDATE #__kunena_attachments SET protected = 32, userid = ' . self::MODERATOR . ' WHERE id = ' . self::IN_POST);

        $this->assertSame(403, $this->task('setinline', self::AUTHOR, ['files_id' => '[1]']));
    }
}
