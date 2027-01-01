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

/**
 * The user list of Aurelia has the cell of the avatar in every row when the column is shown (as Agora): a member without a picture
 * (no avatar integration, or none for him) had no cell, and his name, posts and karma were one column to the left, under the wrong
 * headers.
 */
final class UserListAvatarCellTest extends UnitTestCase
{
    public function testTheCellFollowsTheColumn(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/user/list/default.php');

        $this->assertSame(2, substr_count($source, '<?php if ($config->userlistAvatar) :'), 'The header and the cell.');
        $this->assertStringNotContainsString('<?php if ($avatar) :', $source);
    }
}
