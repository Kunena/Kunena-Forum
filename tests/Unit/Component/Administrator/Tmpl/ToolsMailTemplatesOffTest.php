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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "E-mail templates" says that the forum does not use the templates while the setting is off (the default): it said that Joomla
 * sends the saved texts, and its own test e-mail had them, but the e-mails of the forum did not. (The page needs the backend: its code is
 * read.)
 */
final class ToolsMailTemplatesOffTest extends UnitTestCase
{
    public function testThePageTellsThatTheTemplatesAreNotUsed(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/tmpl/tools/mailpreview.php'));
        $start  = strpos($source, '<?php if (!KunenaConfig::getInstance()->useMailTemplates) : ?>');

        $this->assertNotFalse($start);
        $this->assertStringContainsString('COM_KUNENA_A_USE_MAIL_TEMPLATES', substr($source, $start, (int) strpos($source, '<?php endif ?>', $start) - $start));
    }
}
