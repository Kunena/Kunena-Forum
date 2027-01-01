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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Prune categories" refuses less than one day. The field of the days is a text: an empty field or a word is 0 (the
 * default of the input is for a missing field only), so the date was now and every topic of the selected categories which is not
 * sticky was pruned, deleted for good with the option "Delete"; a negative number put the date in the future. (The task needs a
 * whole site: its code is read.)
 */
final class ToolsPruneDaysTest extends UnitTestCase
{
    public function testLessThanOneDayIsRefusedBeforeThePrune(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/ToolsController.php'));

        $this->assertSame(1, preg_match('/public function prune\(\): void\n    \{(.*?)\n    \}\n/s', $source, $m));

        $refused = strpos($m[1], "if (\$pruneDays < 1) {");

        $this->assertNotFalse($refused, 'Less than one day is refused.');
        $this->assertStringContainsString("Text::_('COM_KUNENA_A_PRUNE_DAYS_INVALID')", $m[1]);
        $this->assertLessThan(strpos($m[1], '$pruneDate ='), $refused, 'Refused before the date of the prune is made.');
        $this->assertLessThan(strpos($m[1], '->purge('), $refused);

        $this->assertMatchesRegularExpression('/^COM_KUNENA_A_PRUNE_DAYS_INVALID\s*=/m', Files::read('src/admin/language/en-GB/com_kunena.views.ini'));
        $this->assertStringContainsString('type="number" min="1"', Files::read('src/admin/tmpl/tools/prune.php'));
    }

    /**
     * A category gives at most 1000 topics a run: when one gave that many, the tool says that more are left. It said that the
     * categories were pruned, and the topics after the first 1000 stayed.
     */
    public function testTheToolSaysWhenMoreTopicsAreLeft(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/ToolsController.php'));

        $this->assertSame(1, preg_match('/public function prune\(\): void\n    \{(.*?)\n    \}\n/s', $source, $m));
        $this->assertStringContainsString('$category->purge($pruneDate, $params, $limit)', $m[1]);
        $this->assertStringContainsString('$category->trash($pruneDate, $params, $limit)', $m[1]);
        $this->assertStringContainsString('$pruned >= $limit', $m[1]);
        $this->assertStringContainsString("Text::sprintf('COM_KUNENA_A_PRUNE_MORE_LEFT', \$limit)", $m[1]);
        $this->assertMatchesRegularExpression('/^COM_KUNENA_A_PRUNE_MORE_LEFT\s*=/m', Files::read('src/admin/language/en-GB/com_kunena.views.ini'));
    }
}
