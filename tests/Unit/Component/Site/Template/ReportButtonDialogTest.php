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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The button "Report" of a message is there when its dialog is: on an own message it opened nothing.
 */
final class ReportButtonDialogTest extends UnitTestCase
{
    public function testTheButtonHasTheConditionOfItsDialog(): void
    {
        foreach (['default.php', 'top/default.php', 'bottom/default.php'] as $file) {
            $source = Files::read('src/site/template/aurelia/layouts/message/item/' . $file);
            $button = strpos($source, "'id' => 'btn_report'");
            $dialog = strpos($source, '<dialog id="report');
            $this->assertIsInt($button);
            $this->assertIsInt($dialog);

            $this->assertStringNotContainsString('<?php if (', substr($source, $button, $dialog - $button), $file);
            $before = substr($source, 0, $button);
            $this->assertStringContainsString('$this->config->userReport', substr($before, strrpos($before, '<?php if (')), $file);
        }
    }
}
