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

namespace Kunena\Tests\Integration\Plugin\Task\Kunena;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Language;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Kunena\Forum\Plugin\Task\Kunena\Extension\Kunena;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The scheduled task "Clean pending attachments" leaves the uploads of a draft: a draft which was continued after a day had lost its files.
 */
final class CleanPendingAttachmentsDraftTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheUploadsOfADraftStay(): void
    {
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_task_kunena/src/Extension/Kunena.php';

        $driver = $this->getDBDriver();
        $driver->setQuery('DELETE FROM #__kunena_drafts')->execute();
        $this->user(10);

        // No file on the disk: a leftover of any age. 1 is in the list of the draft, 2 in its text, 3 in no draft.
        foreach ([1, 2, 3] as $id) {
            $this->insertRow('#__kunena_attachments', [
                'id'       => $id, 'mesid' => 0, 'userid' => 10, 'folder' => 'media/kunena/attachments/no-folder-of-the-tests', 'filename' => "$id.txt",
                'filetype' => 'text/plain', 'size' => 1, 'hash' => '', 'caption' => '', 'inline' => 0, 'protected' => 0, 'filename_real' => "$id.txt",
            ]);
        }

        $this->insertRow('#__kunena_drafts', [
            'user_id' => 10, 'subject' => 'Draft', 'message' => '', 'created_time' => 1, 'modified_time' => 1,
            'fields'  => json_encode(['message' => 'See [attachment=2]2.txt[/attachment]', 'files' => [1]]),
        ]);

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $plugin->setDatabase($driver);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getLanguage')->willReturn($this->createStub(Language::class));
        $plugin->setApplication($app);
        (new ReflectionProperty(Kunena::class, 'snapshot'))->setValue($plugin, ['logCategory' => 'task']);

        // The task runs with the component on only.
        $components = new ReflectionProperty(ComponentHelper::class, 'components');
        $saved      = $components->getValue();
        $components->setValue(null, ['com_kunena' => (object) ['id' => 1, 'enabled' => 1]]);

        try {
            $result = (new ReflectionMethod(Kunena::class, 'cleanPendingAttachments'))->invoke($plugin, $this->createStub(ExecuteTaskEvent::class));
        } finally {
            $components->setValue(null, $saved);
        }

        $this->assertSame(Status::OK, $result);
        $this->assertSame([1, 2], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_attachments ORDER BY id'), 'id')));
    }
}
