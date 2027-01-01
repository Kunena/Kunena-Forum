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
 * The mark "Topic Author" beside a post does not need an avatar: it was gone on a forum without avatars. (The layout needs a whole site: its
 * code is read.)
 */
final class TopicAuthorWithoutAvatarTest extends UnitTestCase
{
    public function testTheMarkIsNotInTheConditionOfTheAvatar(): void
    {
        foreach (['default', 'horizontal'] as $layout) {
            $code   = Files::read('src/site/template/aurelia/layouts/user/profile/' . $layout . '.php');
            $avatar = strpos($code, 'if ($avatar) :');
            $mark   = strpos($code, 'topic-starter');

            $this->assertNotFalse($avatar, $layout);
            $this->assertNotFalse($mark, $layout);

            // The condition of the avatar has ended before the mark: as many ends as beginnings between them, but the one of the mark.
            $between = substr($code, $avatar, $mark - $avatar);
            $this->assertSame(preg_match_all('/\bif \(/', $between) - 1, preg_match_all('/\bendif;/', $between), $layout);
        }
    }
    /**
     * A guest, an anonymous poster and a deleted user have no second name: with the option "Optional username" the box showed "[]".
     */
    public function testAnAuthorWithoutAnAccountHasNoSecondName(): void
    {
        foreach (['default', 'horizontal'] as $layout) {
            $this->assertStringContainsString('if ($optional_username && $user->userid) :', Files::read('src/site/template/aurelia/layouts/user/profile/' . $layout . '.php'), $layout);
        }
    }
}
