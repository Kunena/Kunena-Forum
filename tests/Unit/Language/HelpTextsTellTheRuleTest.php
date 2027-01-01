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

namespace Kunena\Tests\Unit\Language;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Two texts which told another rule than the one of the code: a search needs three characters, not more than three, and the avatar is on the
 * left by default.
 */
final class HelpTextsTellTheRuleTest extends UnitTestCase
{
    public function testTheTextsTellTheRuleOfTheCode(): void
    {
        $this->assertStringContainsString('$q < 3', Files::read('src/site/src/Model/SearchModel.php'));
        $this->assertStringContainsString('should be at least three characters long.', Files::read('src/site/language/en-GB/com_kunena.models.ini'));

        foreach (['agora', 'aurelia'] as $template) {
            $this->assertStringContainsString('<field name="avatarPosition" type="list" default="left"', Files::read("src/site/template/$template/config/config.xml"));
        }

        $this->assertStringContainsString('avatar in the topic view. Default is <em>Left</em>', Files::read('src/site/language/en-GB/com_kunena.templates.ini'));
    }
}
