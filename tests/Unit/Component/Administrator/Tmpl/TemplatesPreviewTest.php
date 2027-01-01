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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The picture of a template in the list of the templates is shown as a picture. It was in a title with the separator "::" of an old script,
 * so the browser showed the code of the image: "Agora::<img loading=lazy border="1" src=...".
 */
final class TemplatesPreviewTest extends UnitTestCase
{
    public function testTheTitleHasNoCode(): void
    {
        $source = Files::read('src/admin/tmpl/templates/default.php');

        $this->assertStringNotContainsString("::<img", $source);
        $this->assertStringNotContainsString('hasTip', $source);
    }

    public function testThePictureIsTheTooltipOfTheLinkWhenTheTemplateHasOne(): void
    {
        $source = Files::read('src/admin/tmpl/templates/default.php');

        $this->assertStringContainsString('is_file(JPATH_SITE . $picture)', $source);

        // Joomla shows an element with the role "tooltip" when the pointer or the keyboard is on the element right before it.
        $this->assertMatchesRegularExpression('~</a>\s*<\?php if \(\$tip !== \'\'\) : \?>\s*<div role="tooltip" id="<\?php echo \$tip; \?>">\s*<img ~', $source);
    }
}
