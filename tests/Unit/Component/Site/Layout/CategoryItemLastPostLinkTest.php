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

namespace Kunena\Tests\Unit\Component\Site\Layout;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The link to the last post of a category in the layout of a category (CategoryItem::getLastPostLink(), for the overrides of
 * category/item) builds its attributes as KunenaLayout does (kunenaforum.link): Joomla's link() takes a text of attributes as it
 * is, so the title went into the tag without quotes, and a subject "x onmouseover=alert(1) y" was an attribute of the link.
 */
final class CategoryItemLastPostLinkTest extends UnitTestCase
{
    public function testTheAttributesAreEscaped(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Layout/Category/CategoryItem.php'));

        $this->assertSame(1, preg_match('/public function getLastPostLink\(.*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString("HTMLHelper::_('kunenaforum.link', \$uri, \$content, \$title, \$class,", $method[0]);
        $this->assertStringNotContainsString("HTMLHelper::_('link',", $method[0]);
    }
}
