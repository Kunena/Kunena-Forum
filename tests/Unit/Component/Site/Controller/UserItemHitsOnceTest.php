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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A visit of a profile is one hit: an address without an Itemid ("SEF redirect" on) counted it before the redirect and again on
 * the page of the redirect (the hits of the profile, of the list of the users and of the statistics of the profiles). (The page
 * needs a whole site: its code is read.)
 */
final class UserItemHitsOnceTest extends UnitTestCase
{
    public function testTheHitIsCountedAfterTheRedirect(): void
    {
        $source   = Files::read('src/site/src/Controller/User/Item/UserItemDisplay.php');
        // The redirect to the address with the menu item (KunenaControllerDisplay::redirectToMenuItem()).
        $redirect = strpos($source, '$this->redirectToMenuItem(');
        $hit      = strpos($source, '$this->profile->uhits++;');

        $this->assertNotFalse($redirect);
        $this->assertNotFalse($hit);
        $this->assertLessThan($hit, $redirect);
    }
}
