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
 * The list of posts in the tabs of a profile has no choice of the time, as the lists of topics there: the tabs show all the posts, and
 * the choice did nothing.
 */
final class ProfilePostsTimeFilterTest extends UnitTestCase
{
    public function testTheChoiceOfTheTimeIsNotInAProfile(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/list/default.php');

        $this->assertMatchesRegularExpression('/<\?php if \(\$heading === \'h1\'\) : \?>\s*<div class="float-end" id="<\?php echo \$ids\[\'time\'\]; \?>">/', $source);
    }
}
