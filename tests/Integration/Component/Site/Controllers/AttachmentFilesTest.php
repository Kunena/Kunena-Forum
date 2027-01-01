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
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Controllers\TopicsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;

/**
 * The files of the attachments on the disk, in a folder of the test, after the tasks of the forum.
 */
final class AttachmentFilesTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected array $settings = ['pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0, 'privateMessage' => 1, 'userDeleteMessage' => 2];

    private string $class = TopicController::class;

    private string $folder = '';

    protected function controller(): string
    {
        return $this->class;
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
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'T', 'posts' => 3, 'attachments' => 2, 'language' => '*', 'first_post_id' => 1, 'first_post_time' => 1001, 'first_post_userid' => 20, 'last_post_id' => 3, 'last_post_time' => 1003, 'last_post_userid' => 20]);

        foreach ([1, 2, 3] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id > 1 ? 1 : 0, 'thread' => 1, 'catid' => 2, 'userid' => 20, 'name' => 'N', 'subject' => 'T', 'time' => 1000 + $id, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $this->folder = 'media/kunena/attachments/test-' . bin2hex(random_bytes(6));
        mkdir(JPATH_ROOT . "/$this->folder/raw", 0777, true);
    }

    protected function tearDown(): void
    {
        $this->nextRequest();
        array_map(unlink(...), array_filter(glob(JPATH_ROOT . "/$this->folder/{,raw/}*", GLOB_BRACE) ?: [], is_file(...)));
        rmdir(JPATH_ROOT . "/$this->folder/raw");
        rmdir(JPATH_ROOT . "/$this->folder");
        parent::tearDown();
    }

    /**
     * The end of the request: the attachments delete their files when PHP lets them go.
     */
    private function nextRequest(): void
    {
        foreach (['_instances', '_messages', '_messagesLoaded'] as $name) {
            (new ReflectionProperty(KunenaAttachmentHelper::class, $name))->setValue(null, []);
        }

        gc_collect_cycles();
    }

    private function attachment(int $id, int $mesid, string $name, int $userid = 20): void
    {
        file_put_contents(JPATH_ROOT . "/$this->folder/$name", 'content');
        $this->insertRow('#__kunena_attachments', ['id' => $id, 'mesid' => $mesid, 'userid' => $userid, 'folder' => $this->folder, 'filename' => $name, 'filename_real' => $name, 'filetype' => 'text/plain', 'size' => 7, 'hash' => '', 'caption' => '', 'protected' => 0]);
    }

    /**
     * "Permanently delete" of a topic without a published post took the uploads of the members who were writing a post.
     */
    #[TestWith([0, 0])]
    #[TestWith([2, 2])]
    #[TestWith([1, 1])]
    #[TestWith([0, 2])]
    public function testThePermanentDeleteOfATopicTakesOnlyItsOwnFiles(int $topic, int $post): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_topics SET hold = $topic")->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET hold = $post")->execute();
        $this->attachment(1, 0, 'being-written.txt', 21);
        $this->attachment(2, 3, 'posted.txt');
        $this->class = TopicsController::class;
        $this->runTask('permdel', 10, ['topics' => [1 => '1']], 'post', 'site');
        $this->nextRequest();

        $this->assertOnlyMessage('COM_KUNENA_BULKMSG_DELETED', 'success');
        $this->assertEquals([['id' => 1]], $this->fetchAll('SELECT id FROM #__kunena_attachments'));
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/being-written.txt");
        $this->assertFileDoesNotExist(JPATH_ROOT . "/$this->folder/posted.txt");
    }
    /**
     * Two attachments with one file, as the old upgrades made them: the other post keeps it, and it goes with the last one.
     */
    public function testAFileOfTwoPostsGoesWithTheLastOne(): void
    {
        $this->attachment(1, 2, 'a.txt');
        $this->attachment(2, 3, 'a.txt');

        foreach ([2 => true, 3 => false] as $post => $stays) {
            $this->runTask('permdelete', 10, ['mesid' => $post], 'get', 'site');
            $this->nextRequest();
            $this->assertSame($stays, is_file(JPATH_ROOT . "/$this->folder/a.txt"), "post $post " . json_encode($this->messages));
        }

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_attachments'));
    }

    public function testAFileOfTwoPostsWhichBecomesPrivateStaysForTheOther(): void
    {
        $this->attachment(1, 2, 'a.txt');
        $this->attachment(2, 3, 'a.txt');
        $this->runTask('edit', 20, ['catid' => 2, 'mesid' => 2, 'subject' => 'T', 'message' => 'Message 2', 'message_private' => 'p', 'attachments' => [1 => 1], 'attachment' => [1 => 1], 'attachment_private' => ['1']], 'post', 'site');
        [$private, $public] = array_column($this->fetchAll('SELECT filename FROM #__kunena_attachments ORDER BY id'), 'filename');

        $this->assertNotSame('a.txt', $private, json_encode($this->messages));
        $this->assertSame('a.txt', $public);
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/$private");
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/a.txt");
    }
    /**
     * Old versions kept a raw copy of an image, with the same name.
     */
    public function testTheRawCopyOfAPrivateFileLeavesItsAddress(): void
    {
        $this->attachment(1, 2, 'secret.txt');
        copy(JPATH_ROOT . "/$this->folder/secret.txt", JPATH_ROOT . "/$this->folder/raw/secret.txt");
        $this->runTask('edit', 20, ['catid' => 2, 'mesid' => 2, 'subject' => 'T', 'message' => 'Message 2', 'message_private' => 'p', 'attachments' => [1 => 1], 'attachment' => [1 => 1], 'attachment_private' => ['1']], 'post', 'site');
        $name = $this->fetchAll('SELECT filename FROM #__kunena_attachments')[0]['filename'];

        $this->assertFileDoesNotExist(JPATH_ROOT . "/$this->folder/raw/secret.txt");
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/raw/$name");
    }
    public function testDiagnosticsDeletesTheFilesOfTheOrphans(): void
    {
        $this->attachment(1, 99, 'orphan.txt');
        $this->attachment(2, 0, 'being-written.txt');
        KunenaDiagnostics::delete('attachmentOrphaned');

        // At once, not at the end of the request: one which was cut off left the files of the removed rows for good.
        $this->assertFileDoesNotExist(JPATH_ROOT . "/$this->folder/orphan.txt");
        $this->nextRequest();

        $this->assertEquals([['id' => 2]], $this->fetchAll('SELECT id FROM #__kunena_attachments'));
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/being-written.txt");
    }
    /**
     * The database finds "cafe.txt" and "café.txt" (and other capitals) equal, but they are two files.
     */
    public function testAFileWithAlmostTheSameNameIsAnotherFile(): void
    {
        $this->attachment(1, 2, 'cafe.txt');
        $this->attachment(2, 3, 'café.txt');
        $this->runTask('permdelete', 10, ['mesid' => 2], 'get', 'site');
        $this->nextRequest();

        $this->assertFileDoesNotExist(JPATH_ROOT . "/$this->folder/cafe.txt");
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/café.txt");
    }
    /**
     * The query which looks for the other post of the file fails: the file stays.
     */
    public function testAFileStaysWhenNobodyKnowsWhetherAnotherPostHasIt(): void
    {
        $this->attachment(101, 2, 'both.txt');
        $this->attachment(102, 3, 'both.txt');
        $this->runTask('undelete', 10, ['id' => 99999999], 'wrong', 'site');
        $driver          = FailingQueryDriver::install($this->getDBDriver());
        $driver->pattern = '/SELECT `folder`,`filename`.*kunena_attachments/s';
        $attachment      = KunenaAttachmentHelper::get(101);
        $attachment->delete();
        unset($attachment);
        $this->nextRequest();

        $this->assertSame(1, $driver->seen);
        $this->assertFileExists(JPATH_ROOT . "/$this->folder/both.txt");
    }
}
