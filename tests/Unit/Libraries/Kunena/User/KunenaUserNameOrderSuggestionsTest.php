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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The suggestions of names while a name is typed (the search of the users, the recipient of the inbox): "mat" gave Admata, Aftermath
 * and amateur before Matias, in the order of the usernames, so on a big forum the name which was meant was not among the ten.
 */
final class KunenaUserNameOrderSuggestionsTest extends UnitTestCase
{
    public function testTheNamesWhichStartWithTheTextComeFirst(): void
    {
        $this->assertSame(
            ['Matias', 'mattie', 'Admata', 'Aftermath', 'amateur'],
            KunenaUserName::orderSuggestions(['Admata', 'Aftermath', 'amateur', 'Matias', 'mattie'], 'mat'),
        );
    }

    public function testTheCaseOfTheTextAndItsSpacesDoNotMatter(): void
    {
        $this->assertSame(['Matias', 'Admata'], KunenaUserName::orderSuggestions(['Admata', 'Matias'], '  MAT '));
    }

    public function testEachPartIsInAlphabeticalOrderWithoutRegardToCase(): void
    {
        $this->assertSame(
            ['ab', 'Ac', 'bAx', 'Bay', 'zab'],
            KunenaUserName::orderSuggestions(['zab', 'Bay', 'Ac', 'bAx', 'ab'], 'a'),
        );
    }

    public function testANameComesOnceAndAnEmptyNameNot(): void
    {
        $this->assertSame(['Tom & Jerry'], KunenaUserName::orderSuggestions(['Tom & Jerry', '', 'Tom & Jerry'], 'tom'));
    }

    public function testATextWithAccentsMatchesTheStartOfTheName(): void
    {
        $this->assertSame(['Émile', 'Chloé'], KunenaUserName::orderSuggestions(['Chloé', 'Émile'], 'émi'));
    }

    public function testNoTextKeepsTheAlphabeticalOrder(): void
    {
        $this->assertSame(['anna', 'Bob'], KunenaUserName::orderSuggestions(['Bob', 'anna'], ''));
    }
}
