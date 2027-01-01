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
 * The topics in the tabs of a profile have no choice of the time (the tabs show all of them): a tab without topics had it, and it did
 * nothing. The input of the list is the one of the page only when the list has topics.
 */
final class ProfileTopicsTimeFilterTest extends UnitTestCase
{
    public function testTheViewIsTheOneOfThePage(): void
    {
        foreach (['agora', 'aurelia'] as $template) {
            $source = Files::read('src/site/template/' . $template . '/layouts/topic/list/default.php');

            $this->assertMatchesRegularExpression('/\$view\s+= Factory::getApplication\(\)->getInput\(\)->getWord\(\'view\'\);/', $source, $template);
            $this->assertStringContainsString('<?php if ($view != \'user\' && isset($this->state)) : ?>', $source, $template);
        }
    }
}
