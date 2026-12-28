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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The reason and the text of a report in the tool "Reports overview" were joined and trimmed with trim($text, ' —'): trim() takes
 * away bytes, so a text which ends with "р" (as "мусор") or begins with "“" lost a byte of its letter, and the escape of the
 * broken text was empty: the report showed nothing. (The page needs the backend: its code is read.)
 */
class ToolsReportsReasonTest extends UnitTestCase
{
    public function testTheReasonAndTheTextOfAReportAreShown(): void
    {
        // What the old line made of a Russian report.
        $this->assertSame('', htmlspecialchars(trim('Spam' . ' — ' . 'мусор', ' —'), ENT_QUOTES, 'UTF-8'));

        $source = Files::read('src/admin/tmpl/tools/reports.php');

        $this->assertStringNotContainsString("' —')", $source);
        $this->assertStringContainsString("implode(' — ', array_filter([\$item['reason'], \$item['text']], strlen(...)))", $source);

        // The parts as the page joins them now.
        $this->assertSame('Spam — мусор', implode(' — ', array_filter(['Spam', 'мусор'], strlen(...))));
        $this->assertSame('“мусор', implode(' — ', array_filter(['', '“мусор'], strlen(...))));
    }

    /**
     * The list of the edits by moderators names the author of a post whose account is deleted: it showed "#57", and the name is in the post.
     * (The layout needs a whole site: its expression is run alone.)
     */
    public function testTheAuthorWithoutAnAccountHasTheNameOfThePost(): void
    {
        preg_match('/<td>.*?\$this->escape\((\(string\) \(\(.*\$edit\[\'name\'\].*)\) \?><\/td>/', Files::read('src/admin/tmpl/tools/moderatoredits.php'), $code);
        $this->assertNotEmpty($code, 'The name of the post comes after the one of the account.');

        // phpcs:ignore Squiz.PHP.Eval.Discouraged
        $name = eval('return static fn (array $report, array $edit): string => ' . $code[1] . ';');

        $this->assertSame('ann', $name(['names' => [57 => 'ann']], ['userid' => 57, 'name' => 'Old']));
        $this->assertSame('Old', $name(['names' => []], ['userid' => 57, 'name' => 'Old']));
        $this->assertSame('#57', $name(['names' => []], ['userid' => 57, 'name' => '']));
        $this->assertSame('Guest', $name(['names' => []], ['userid' => 0, 'name' => 'Guest']));
    }
}
