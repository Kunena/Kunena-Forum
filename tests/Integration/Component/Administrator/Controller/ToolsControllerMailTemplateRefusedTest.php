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

use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Forum\Libraries\Tools\KunenaMailPreview;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The tool "E-mail templates": a save which is refused (a subject of only spaces) keeps the texts for the form. It had the stored texts again, and everything
 * which was typed was gone.
 */
final class ToolsControllerMailTemplateRefusedTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected function controller(): string
    {
        return ToolsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_ADMIN') || \define('KPATH_ADMIN', \dirname(__DIR__, 5) . '/src/admin');
    }

    public function testTheTypedTextsAreKept(): void
    {
        $this->user(10);
        $template = array_key_first(KunenaMailPreview::TEMPLATES);

        $this->runTask('saveMailTemplate', 10, ['template' => $template, 'language' => 'en-GB', 'subject' => ' ', 'body' => 'My long text', 'htmlbody' => ''], 'post', 'administrator');

        $this->assertSame('error', $this->messages[0][1] ?? '');
        $typed = $this->userState['com_kunena.tools.mailpreview.typed'] ?? [];
        $this->assertSame(['My long text', $template, 'en-GB'], [$typed['body'] ?? '', $typed['template'] ?? '', $typed['language'] ?? '']);

        // The page needs a whole site: its code is read.
        $this->assertStringContainsString("getUserState('com_kunena.tools.mailpreview.typed')", Files::read('src/admin/src/View/Tools/HtmlView.php'));
    }
}
