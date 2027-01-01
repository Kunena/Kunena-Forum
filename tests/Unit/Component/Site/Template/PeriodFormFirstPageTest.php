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
 * Another period opens the first page of the new list: the form was sent to the address of the page, with its start in it. (The lists need a
 * whole site: their code is read.)
 */
final class PeriodFormFirstPageTest extends UnitTestCase
{
    public function testTheFormOfThePeriodHasNoStart(): void
    {
        foreach (['aurelia/layouts/topic/list' => 1, 'agora/layouts/topic/list' => 1, 'aurelia/layouts/message/list' => 2] as $layout => $forms) {
            $code = Files::read('src/site/template/' . $layout . '/default.php');

            $this->assertStringNotContainsString('action="<?php echo $this->escape(Uri::getInstance()->toString()); ?>"', $code, $layout);
            $this->assertSame($forms, substr_count($code, 'action="<?php echo $this->escape($firstPage); ?>"'), $layout);
            // Without the start, and without the period of the address (KunenaRouteFirstPageOfListTest).
            $this->assertStringContainsString('$firstPage = KunenaRoute::firstPageOfList(Uri::getInstance()->toString());', $code, $layout);
        }
    }
}
