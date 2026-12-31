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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The flood protection is for the reports too: each report is an e-mail to every moderator, and a member could send any number.
 */
class ReportFloodTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testAReportWaitsForTheFloodProtection(): void
    {
        $report = self::method('site/src/Controllers/TopicController.php', 'report');
        $check  = strpos($report, '$floodCache->get($floodKey) > time() - $flood');

        $this->assertIsInt($check);
        $this->assertLessThan(strpos($report, '->reportMessage('), $check);
        $this->assertLessThan(strpos($report, 'KunenaEmail::send('), $check);
    }
}
