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

use Kunena\Forum\Libraries\Tools\KunenaBrokenLinks;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Broken links in posts" keeps an answer for a week, and the page counts the links which are left to check (its button is off
 * at 0). An older answer was not counted: once every link had an answer, no link could be checked again.
 */
final class ToolsBrokenLinksLeftTest extends UnitTestCase
{
    /**
     * The number of links left, as the code at the start of the page counts it (the page itself needs the backend).
     */
    private static function left(array $links): int
    {
        [$code] = explode("\n?>", str_replace("\r\n", "\n", Files::read('src/admin/tmpl/tools/brokenlinks.php')), 2);
        $page   = new class () {
            public array $tool = [];

            public function run(string $code): int
            {
                eval($code);

                return $left ?? -1;
            }
        };
        $page->tool = ['links' => $links, 'posts' => 1];

        return $page->run((string) preg_replace('/^<\?php/', '', $code));
    }

    public function testAnAnswerOlderThanAWeekIsLeftToCheck(): void
    {
        $this->requireJoomla();

        $link = static fn (int $checked, ?string $verdict): array => ['posts' => [], 'code' => 404, 'checked' => $checked, 'verdict' => $verdict];
        $new  = $link(time() - 86400, KunenaBrokenLinks::OK);
        $old  = $link(time() - 8 * 86400, KunenaBrokenLinks::BROKEN);

        $this->assertSame(0, self::left(['https://a.example/' => $new]));
        $this->assertSame(1, self::left(['https://a.example/' => $new, 'https://b.example/' => $old]));
        $this->assertSame(2, self::left(['https://b.example/' => $old, 'https://c.example/' => $link(0, null)]));
    }
}
