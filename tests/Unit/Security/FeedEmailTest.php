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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The feeds give the e-mail address of an author only to a reader who may see it on the profile.
 */
class FeedEmailTest extends UnitTestCase
{
    public function testTheAddressNeedsTheRight(): void
    {
        foreach (['Category/Feed/CategoryDisplay.php', 'Topics/Feed/TopicsDisplay.php'] as $file) {
            $code = Files::read('src/site/src/Controller/Application/' . $file);

            $this->assertMatchesRegularExpression('/if \([^\n]+canDisplayEmail\([^\n]+\{\n\s+\$item->authorEmail = /', $code, $file);
        }
    }
}
