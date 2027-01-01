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

namespace Kunena\Tests\Unit\Libraries\Kunena\Error;

use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The debug mode prints the warnings of the forum, not those which the code silenced with @ (the end of the buffers before a JSON answer).
 */
final class KunenaErrorSilencedTest extends UnitTestCase
{
    public function testAWarningSilencedWithAnAtIsNotPrinted(): void
    {
        $this->requireJoomla();
        $debug = KunenaError::$debug;
        $level = error_reporting(E_ALL);

        KunenaError::$debug = true;
        set_error_handler(static fn (int $number, string $text): bool => KunenaError::errorHandler((string) $number, $text, '/components/com_kunena/a.php', '1') || true);
        ob_start();

        try {
            @trigger_error('silenced', E_USER_WARNING);
            trigger_error('shown', E_USER_WARNING);
        } finally {
            $output = (string) ob_get_clean();
            restore_error_handler();
            error_reporting($level);
            KunenaError::$debug = $debug;
        }

        $this->assertStringContainsString('shown', $output);
        $this->assertStringNotContainsString('silenced', $output);
    }
}
