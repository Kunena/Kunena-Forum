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
 * The label of each social site of the profile form is the label of its own field (both templates use this layout): they were all
 * the labels of the personal text, so a click on "Facebook" went into the personal text and a screen reader gave the fields of the
 * social sites no name.
 */
final class ProfileEditSocialLabelTest extends UnitTestCase
{
    public function testEachSocialFieldHasItsLabel(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/user/edit/profile/default.php');

        $this->assertStringContainsString('<label for="social<?php echo $key; ?>">', $source);
        $this->assertSame(1, substr_count($source, '<label for="personalText">'), 'Only the personal text.');
    }
}
