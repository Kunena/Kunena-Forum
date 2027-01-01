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
 * The button of the system report copies it on a site without HTTPS too: the browser has no navigator.clipboard there, so the button
 * ended in an error and did nothing.
 */
final class ToolsReportCopyTest extends UnitTestCase
{
    public function testTheReportIsCopiedWithoutTheClipboardOfTheBrowser(): void
    {
        $source = Files::read('src/admin/tmpl/tools/report.php');

        $this->assertStringContainsString('document.execCommand("copy")', $source);
        $this->assertLessThan(
            strpos($source, 'navigator.clipboard.writeText('),
            (int) strpos($source, 'if (navigator.clipboard && window.isSecureContext)') ?: PHP_INT_MAX,
            'Asked for before it is used.',
        );
        $this->assertLessThan(strpos($source, 'navigator.clipboard.writeText('), strpos($source, 'input.select()'), 'Selected in any case.');
    }
}
