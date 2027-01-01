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
 * The breadcrumb tells a screen reader which entry is the current page: the last one. It was always the first one, the start of the forum.
 */
final class BreadcrumbCurrentPageTest extends UnitTestCase
{
    public function testOnlyTheLastEntryIsTheCurrentPage(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/widget/breadcrumb/default.php');

        $this->assertStringNotContainsString('active" aria-current="page"', $code);
        $this->assertStringContainsString('$pathway !== [] ? \'\' : \' aria-current="page"\'', $code);
        $this->assertStringContainsString('$key === array_key_last($pathway) ? \' aria-current="page"\'', $code);
    }
}
