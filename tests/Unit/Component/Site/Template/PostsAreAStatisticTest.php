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
 * "Show User Statistics" is about "statistics like number of user posts": with the option off the number of posts (and the karma beside a
 * message) was still shown.
 */
final class PostsAreAStatisticTest extends UnitTestCase
{
    public function testTheNumberOfPostsFollowsTheOption(): void
    {
        foreach (['profile/default.php', 'profile/horizontal.php'] as $file) {
            $code = Files::read('src/site/template/aurelia/layouts/user/' . $file);

            $this->assertStringContainsString('if ($show && $user->posts >= 1)', $code, $file);
            $this->assertStringContainsString('if ($show && $canseekarma', $code, $file);
        }

        foreach (['agora', 'aurelia'] as $template) {
            $code = Files::read("src/site/template/$template/layouts/user/item/summary/default.php");

            $this->assertStringContainsString('if ($this->config->showUserStats && !empty($this->profile->posts))', $code, $template);
        }
    }
    /**
     * Beside a message the thank yous and the points go with the option too (KunenaUser::getSideProfile()): the profile page showed them.
     */
    public function testTheThankYousAndThePointsFollowTheOption(): void
    {
        foreach (['agora', 'aurelia'] as $template) {
            $code = Files::read("src/site/template/$template/layouts/user/item/summary/default.php");

            $this->assertStringContainsString('if ($this->config->showUserStats && !empty($this->profile->thankyou) && $this->config->showThankYou)', $code, $template);
            $this->assertStringContainsString('if ($this->config->showUserStats && !empty($this->points))', $code, $template);
        }
    }
}
