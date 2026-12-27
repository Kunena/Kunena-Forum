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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\TemplateController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A refused button of the template manager goes back to the list, where its message is shown: the page stayed empty ("Edit" without a
 * chosen template or of a folder which is gone, the SCSS files of a template without them).
 */
class TemplateControllerRefusedTest extends ControllerTestCase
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
}
