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
 * "Gender: Unknown" stood beside almost every post with the profile above or below it: getGender() gives that text, which is never empty.
 */
final class GenderOnlyWhenKnownTest extends UnitTestCase
{
    public function testTheGenderIsShownWhenItIsKnown(): void
    {
        foreach (['aurelia/layouts/user/profile/horizontal', 'aurelia/layouts/user/item/summary/default', 'agora/layouts/user/item/summary/default'] as $layout) {
            $code = Files::read('src/site/template/' . $layout . '.php');

            $this->assertMatchesRegularExpression('/if \\(\\$(user|this->profile)->gender\\) :.{0,260}COM_KUNENA_MYPROFILE_GENDER/s', $code, $layout);
        }
    }
}
