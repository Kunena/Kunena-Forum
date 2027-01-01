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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\TemplateController;
use Kunena\Forum\Administrator\Model\TemplateModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;

/**
 * A refused button of the template manager goes back to the list, where its message is shown: the page stayed empty ("Edit" without a
 * chosen template or of a folder which is gone, the SCSS files of a template without them).
 */
final class TemplateControllerRefusedTest extends ControllerTestCase
{
    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return TemplateController::class;
    }

    #[TestWith(['edit', []])]
    #[TestWith(['edit', ['cid' => ['no-such-template']]])]
    #[TestWith(['chooseScss', ['cid' => ['no-such-template']]])]
    public function testTheListIsShownWithTheMessage(string $task, array $request): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $this->user(10);

        $this->runTask($task, 10, $request, 'post', 'administrator');

        $this->assertCount(1, $this->messages);
        $this->assertStringContainsString('view=templates', (string) $this->redirect);
    }

    /**
     * The settings of a template which was uninstalled while they were open are refused: the save made its folder again.
     */
    #[TestWith(['save'])]
    #[TestWith(['applychanges'])]
    public function testTheSettingsOfAnUninstalledTemplateMakeNoFolder(string $task): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $name           = 'uninstalled' . bin2hex(random_bytes(6));
        $folder         = KPATH_SITE . '/template/' . $name;
        $this->rights[] = 'core.admin:com_kunena';
        $this->user(10);

        try {
            @$this->runTask($task, 10, ['jform' => ['editorType' => 'ckeditor', 'avatarType' => 'x'], 'templatename' => $name], 'post', 'administrator');

            $this->assertOnlyMessage('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_FOUND', 'error');
            $this->assertDirectoryDoesNotExist($folder);
        } finally {
            if (is_dir($folder)) {
                unlink($folder . '/config/params.ini');
                rmdir($folder . '/config');
                rmdir($folder);
            }
        }
    }

    /**
     * A style sheet which cannot be written comes back in its editor with what was typed: the list came, and the text was lost.
     */
    #[TestWith(['applyCss'])]
    #[TestWith(['saveCss'])]
    public function testTheTypedStylesAreNotLost(string $task): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        \defined('KPATH_MEDIA') || \define('KPATH_MEDIA', \dirname(__DIR__, 5) . '/src/media/kunena');
        // A folder with the name of the file: it cannot be written.
        $name           = 'unwritable' . bin2hex(random_bytes(6)) . '.css';
        $file           = KPATH_MEDIA . '/core/css/' . $name;
        $this->rights[] = 'core.admin:com_kunena';
        $this->user(10);
        mkdir($file, 0777, true);

        try {
            @$this->runTask($task, 10, ['cid' => ['aurelia'], 'filename' => $name, 'filecontent' => 'a > b {}', 'task' => $task], 'post', 'administrator');
        } finally {
            rmdir($file);
        }

        $this->assertSame(['error'], array_column($this->messages, 1));
        $this->assertStringContainsString('layout=editcss', (string) $this->redirect);

        $this->userState['kunena.editCss.filename'] = $name;
        $model                                      = (new ReflectionClass(TemplateModel::class))->newInstanceWithoutConstructor();
        $this->assertSame('a &gt; b {}', $model->getFileContentParsed());
        $this->assertNull($model->getFileContentParsed(), 'Once.');
    }

    /**
     * Who manages the forum, but may not install extensions nor administer Kunena, changed the look of the forum for everybody and emptied the
     * settings of a template.
     */
    #[TestWith(['restore', ['templatename' => 'no-such-template']])]
    #[TestWith(['save', ['templatename' => '', 'jform' => ['avatarType' => 'x']]])]
    #[TestWith(['applychanges', ['templatename' => '', 'jform' => ['avatarType' => 'x']]])]
    #[TestWith(['saveScss', ['cid' => ['no-such-template'], 'filename' => 'no-scss.txt', 'filecontent' => '']])]
    #[TestWith(['applyCss', ['cid' => ['no-such-template'], 'filename' => 'no-css.txt', 'filecontent' => '']])]
    public function testWhoOnlyManagesTheForumDoesNotChangeTheFilesOfATemplate(string $task, array $request): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        $this->user(10);

        $this->runTask($task, 10, $request, 'post', 'administrator');
        $this->assertOnlyMessage('JERROR_ALERTNOAUTHOR', 'error');

        // An administrator of Kunena comes further (the template is not there, and the name of the file is refused: nothing is written).
        $this->messages = [];
        $this->rights[] = 'core.admin:com_kunena';
        $this->runTask($task, 10, $request, 'post', 'administrator');
        $this->assertCount(1, $this->messages);
        $this->assertStringNotContainsString('JERROR_ALERTNOAUTHOR', json_encode($this->messages));
    }
}
