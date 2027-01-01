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
 * The page New topic without a category in its address (the tab bar of Agora, a menu item) had an empty step in its breadcrumb
 * ("Forum › › New"): the category of the address is then an empty one, without a name. Its steps are only added for a category
 * which exists. Agora uses this page. (The page needs a whole site: its code is read.)
 */
final class TopicCreateBreadcrumbTest extends UnitTestCase
{
    public function testTheCategoryStepsAreOnlyThereForACategoryWhichExists(): void
    {
        $page = str_replace("\r\n", "\n", Files::read('src/site/template/aurelia/pages/topic/create/default.php'));

        $guard = strpos($page, 'if ($content->category->exists()) {');
        $steps = strpos($page, '    $parents   = KunenaCategoryHelper::getParents($content->category->id);');
        $new   = strpos($page, "Text::_('COM_KUNENA_NEW')");

        $this->assertNotFalse($guard);
        $this->assertNotFalse($steps);
        $this->assertNotFalse($new);
        $this->assertLessThan($steps, $guard);
        $this->assertGreaterThan(strpos($page, "\n}\n", $steps), $new, 'The step New is there in both cases.');
    }
}
