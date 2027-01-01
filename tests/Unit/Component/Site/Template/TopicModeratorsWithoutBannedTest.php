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
 * The page of a topic names the moderators as the page of its category does: without the banned ones. (The page needs a whole site: its code is
 * read.)
 */
final class TopicModeratorsWithoutBannedTest extends UnitTestCase
{
    public function testABannedModeratorIsNotNamed(): void
    {
        foreach (['aurelia', 'agora/layoutsets/chat', 'agora/layoutsets/columns'] as $folder) {
            $code = Files::read('src/site/template/' . $folder . '/layouts/topic/item/default.php');

            $this->assertStringContainsString('getModerators(', $code, $folder);
            $this->assertDoesNotMatchRegularExpression('/(?<!withoutBanned\()\$this->category->getModerators\(/', $code, $folder);
        }
    }
}
