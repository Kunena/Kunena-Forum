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
 * The checkboxes of "My subscriptions" of the categories have a name: a screen reader said "checkbox" for each of them.
 */
final class CategorySubscriptionCheckboxTest extends UnitTestCase
{
    public function testTheCheckboxHasTheNameOfItsCategory(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/category/list/row/default.php');

        $this->assertSame(1, preg_match('/<input class="kcheckallcategory".*?\/>/s', $source, $m));
        $this->assertStringContainsString('aria-label="<?php echo $this->escape($this->category->name); ?>"', $m[0]);
    }
}
