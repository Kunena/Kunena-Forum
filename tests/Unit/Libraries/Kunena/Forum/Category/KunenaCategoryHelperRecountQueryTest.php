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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Category;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The count of one category (after each deleted topic) read all topics of the forum in the innermost of its queries.
 */
final class KunenaCategoryHelperRecountQueryTest extends UnitTestCase
{
    public function testTheInnermostQueryReadsItsCategoriesOnly(): void
    {
        $code = Files::read('src/libraries/kunena/src/Forum/Category/KunenaCategoryHelper.php');

        $this->assertMatchesRegularExpression('/max\\(last_post_time\\) as last_post_time.{0,260}AND \\{\\$own\\}\\s+GROUP BY category_id\\) AS temp/s', $code);
        $this->assertStringContainsString("\$own          = 'category_id IN (' . \$categoryList . ')';", $code);
    }
}
