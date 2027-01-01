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
 * A post can have several attached images: the box of one has no id, which would be on the page several times.
 */
final class AttachmentImageWithoutIdTest extends UnitTestCase
{
    public function testTheBoxOfAnImageHasNoFixedId(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\sid="[^"<]+"/', Files::read('src/site/template/system/layouts/bbcode/attachment/image.php'));
    }
}
