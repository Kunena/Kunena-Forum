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
 * The button which folds a section on the index of Agora has the name of the section, as in Aurelia: a screen reader told the same name for
 * all of them.
 */
final class AgoraSectionToggleNameTest extends UnitTestCase
{
    public function testTheButtonNamesItsSection(): void
    {
        $code = Files::read('src/site/template/agora/layouts/category/index/default.php');

        $this->assertStringContainsString('aria-label="<?php echo $this->escape(Text::sprintf(\'COM_KUNENA_TOGGLE_NAMED\', $section->name)); ?>"', $code);
    }
}
