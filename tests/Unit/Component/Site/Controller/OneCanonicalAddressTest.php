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
 * A category and a profile have one canonical address: the one of the links of the forum. A category was an original under every menu item, and a profile under
 * every name behind its id (the old name after a rename). (The pages need a whole site: their code is read; one-canonical-address.cy.js asks for them.)
 */
final class OneCanonicalAddressTest extends UnitTestCase
{
    public function testTheMenuItemOfTheRequestIsNotInTheAddressOfTheCategory(): void
    {
        $code = Files::read('src/site/src/Controller/Category/Topics/CategoryTopicsDisplay.php');

        $this->assertStringContainsString("getCanonicalUri(['option', 'view', 'catid'], ", $code);
    }

    public function testAProfileHasTheAddressOfItsLinks(): void
    {
        $code = Files::read('src/site/src/Controller/User/Item/UserItemDisplay.php');

        $this->assertStringContainsString('$this->setCanonicalLink($doc, KunenaSocialMeta::canonicalUrl($address));', $code);
    }
    /**
     * An address without a menu item (the ones of the backend) asked for the menu item "Profile" without the member: a logged-in member was sent to the
     * address of another member under it, which a guest cannot open.
     */
    public function testTheMenuItemOfAProfileIsAskedWithItsMember(): void
    {
        $this->assertStringContainsString(
            'KunenaRoute::getItemID("index.php?option=com_kunena&view=user&userid={$userid}")',
            Files::read('src/site/src/Controller/User/Item/UserItemDisplay.php'),
        );
    }
}
