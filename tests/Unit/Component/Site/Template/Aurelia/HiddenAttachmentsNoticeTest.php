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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A guest who may not see the files of a post is told that there are some: only with the profile above or below the post, not with the
 * default position beside it.
 */
final class HiddenAttachmentsNoticeTest extends UnitTestCase
{
    public function testEveryPositionOfTheProfileTellsIt(): void
    {
        foreach (['', 'top/', 'bottom/'] as $position) {
            $code = Files::read('src/site/template/aurelia/layouts/message/item/' . $position . 'default.php');

            $this->assertMatchesRegularExpression('/\\$attachs\\s*= \\$message->getNbAttachments\\(\\);/', $code, $position);
            $this->assertStringContainsString('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG_SIMPLE', $code, $position);
            $this->assertStringContainsString('&& $attachs->inline < $attachs->image + $attachs->file &&', $code, 'A picture in the text tells it there.');
            $this->assertStringContainsString('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE_MULTIPLES', $code, $position);
        }
    }
}
