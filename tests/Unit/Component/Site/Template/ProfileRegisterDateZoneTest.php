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
 * The profile shows the day of the registration in the time zone of the reader, as the list of the members: it was the day in UTC, so in Sydney somebody who
 * registered this morning was there since "Yesterday". (The layout needs a whole site: its code is read.)
 */
final class ProfileRegisterDateZoneTest extends UnitTestCase
{
    public function testTheDayIsTheOneOfTheReader(): void
    {
        foreach (['agora', 'aurelia'] as $template) {
            $code = Files::read('src/site/template/' . $template . '/layouts/user/item/summary/default.php');

            $this->assertStringContainsString("getRegisterDate()->toKunena('date_today')", $code, $template);
        }
    }
}
