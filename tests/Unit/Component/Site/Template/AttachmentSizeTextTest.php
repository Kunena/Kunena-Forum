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
 * The size of an attached file, behind the button with the information, was told in English in every language.
 */
final class AttachmentSizeTextTest extends UnitTestCase
{
    public function testTheLabelOfTheSizeIsALanguageKey(): void
    {
        foreach (['aurelia', 'system'] as $template) {
            $source = Files::read('src/site/template/' . $template . '/layouts/attachment/item/textlink.php');

            $this->assertStringNotContainsString('Filesize:', $source, $template);
            $this->assertStringContainsString("Text::_('COM_KUNENA_FILESIZE')", $source, $template);
        }
    }
}
