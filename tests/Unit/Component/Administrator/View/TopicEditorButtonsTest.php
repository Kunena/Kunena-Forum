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

namespace Kunena\Tests\Unit\Component\Administrator\View;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The editor of the backend is CKEditor, whose setting "editorButtons" is the list of the buttons to leave out. With SCEditor on the forum it
 * is the list of the buttons to show: the editor of the backend removed them all. (The view needs a whole site: its code is read.)
 */
final class TopicEditorButtonsTest extends UnitTestCase
{
    public function testTheButtonsOfTheOtherEditorAreNotUsed(): void
    {
        $this->assertMatchesRegularExpression(
            '/\$buttons = \$params->get\(\'editorType\'\) === \'sceditor\' \? \'\' : \(string\) \$params->get\(\'editorButtons\', \'\'\);/',
            Files::read('src/admin/src/View/Topic/HtmlView.php'),
        );
    }
    /**
     * The dialogs of the editor need the modals of Bootstrap: the buttons Emoticons, Map and Video did nothing, the script was not on the page.
     */
    public function testTheModalsOfTheDialogsAreLoaded(): void
    {
        $this->assertStringContainsString("HTMLHelper::_('bootstrap.modal');", Files::read('src/admin/src/View/Topic/HtmlView.php'));
    }
}
