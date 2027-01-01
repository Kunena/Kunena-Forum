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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The box of the author beside (or above) a message shows his points and medals of the activity integration (Community Builder...).
 * Nothing set the variables which it read since Kunena 6.1, so they were in the profile only.
 * (The layout needs a whole site: its code is read.)
 */
final class ProfileBoxPointsTest extends UnitTestCase
{
    public static function layouts(): array
    {
        return ['beside the message' => ['default'], 'above the message' => ['horizontal']];
    }

    #[DataProvider('layouts')]
    public function testThePointsAndMedalsComeFromTheIntegration(string $layout): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/user/profile/' . $layout . '.php');

        foreach (['points' => 'getUserPoints', 'medals' => 'getUserMedals'] as $name => $method) {
            $set  = strpos($source, '->' . $method . '(');
            $show = strpos($source, 'if (!empty($' . $name . '))');

            $this->assertNotFalse($set, "Nothing sets \${$name}");
            $this->assertGreaterThan($set, $show);
            $this->assertDoesNotMatchRegularExpression('/\$(?:this|user)->' . $name . '\b/', $source);
        }
    }
}
