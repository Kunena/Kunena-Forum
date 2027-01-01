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
 * "Clear Cache" in the settings of the profile clears what the template remembers in the browser. The script of the button is only
 * loaded with the option of the template which remembers it (off by default): without it the button did nothing at all.
 * (The layout needs a whole site: its code is read.)
 */
final class ClearStorageButtonTest extends UnitTestCase
{
    public function testTheButtonIsOnlyThereWithItsScript(): void
    {
        $template = Files::read('src/site/template/aurelia/template.php');
        $layout   = Files::read('src/site/template/aurelia/layouts/user/edit/settings/default.php');

        // The script follows the option.
        $this->assertMatchesRegularExpression("/params->get\('localstorage'\);\s+if \(.storage\) \{\s+.this->addScript\('localstorage\.js'\);/", $template);

        // The button too. Nothing gives the template to this layout: with $this->ktemplate the button was never there.
        $start = strpos($layout, "if (KunenaFactory::getTemplate()->params->get('localstorage')) : ?>");
        $this->assertNotFalse($start);
        $row = substr($layout, $start, (int) strpos($layout, '<?php endif; ?>', $start) - $start);

        $this->assertStringContainsString('id="clear-kunena-storage-button"', $row);
        $this->assertSame(1, substr_count($layout, 'clear-kunena-storage-button'));
    }
}
