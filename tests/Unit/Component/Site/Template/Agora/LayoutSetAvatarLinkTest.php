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

namespace Kunena\Tests\Unit\Component\Site\Template\Agora;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The option "Edit avatar by clicking on avatar" in the layouts Chat and Cards: the avatar opened the profile, as with the option off.
 * (The layouts need a whole site: their code is read.)
 */
final class LayoutSetAvatarLinkTest extends UnitTestCase
{
    public static function layouts(): array
    {
        return [
            'Chat'  => ['chat/layouts/topic/item/message/default.php'],
            'Cards' => ['cards/layouts/topic/row/default.php'],
        ];
    }

    #[DataProvider('layouts')]
    public function testTheAvatarFollowsTheOption(string $layout): void
    {
        $this->assertMatchesRegularExpression('/->getLink\(\$avatar, .*config->avatarEdit\)/', Files::read("src/site/template/agora/layoutsets/$layout"));
    }
}
