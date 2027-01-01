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
 * The search box of a topic searches all its posts, not only those of the default period of the search (a year): nothing was found in an old
 * topic, without a word about the period.
 */
final class SearchInTopicPeriodTest extends UnitTestCase
{
    public function testTheBoxOfATopicSearchesAllItsPosts(): void
    {
        $layout = Files::read('src/site/template/aurelia/layouts/widget/search/topic.php');

        $this->assertMatchesRegularExpression('/if \(isset\(\$this->id\)\).*name="ids\[\]".*<input type="hidden" name="searchdate" value="all" \/>.*endif/s', $layout);
    }
}
