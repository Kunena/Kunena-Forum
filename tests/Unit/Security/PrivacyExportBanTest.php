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
 * The export of the data of a banned user has no notes of the moderators (the private reason was left out, the comments were not).
 */
class PrivacyExportBanTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheCommentsAreLeftOut(): void
    {
        $export = self::method('plugins/plg_privacy_kunena/src/Extension/Kunena.php', 'createKunenaUserbannedDomain');

        $this->assertMatchesRegularExpression("/\\\$excluded = \[[^\]]*'reason_private', 'comments'/", $export);
    }
}
