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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The karma of an author beside a message: the number of a karma below zero was left out ("Karma: "), so it looked like none.
 */
final class NegativeKarmaTest extends UnitTestCase
{
    public static function layouts(): array
    {
        return [
            'beside the message' => ['src/site/template/aurelia/layouts/user/profile/default.php'],
            'above the message'  => ['src/site/template/aurelia/layouts/user/profile/horizontal.php'],
        ];
    }

    #[DataProvider('layouts')]
    public function testANegativeKarmaIsShown(string $file): void
    {
        $source = Files::read($file);

        $this->assertStringContainsString('if ((int) $user->karma !== 0) :', $source);
        $this->assertStringNotContainsString('$user->karma > 0', $source);
    }
}
