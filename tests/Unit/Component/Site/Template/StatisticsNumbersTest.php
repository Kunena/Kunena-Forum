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
 * The numbers of the statistics in Aurelia were in the bars, which cut them off: a short bar showed a part of its number or nothing.
 */
final class StatisticsNumbersTest extends UnitTestCase
{
    public function testTheNumberIsBesideTheBar(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/statistics/general/default.php');

        $this->assertMatchesRegularExpression('/<\?php echo \$item->count; \?>\s*<div class="progress" aria-hidden="true">/', $source);
        $this->assertSame(1, substr_count($source, '$item->count'));
    }
}
