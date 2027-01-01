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
 * The marks of a topic in the lists: every layout tells the member that he posted in it, and that he follows its author.
 */
final class TopicRowMarksTest extends UnitTestCase
{
    public function testEveryRowHasTheMarks(): void
    {
        foreach (['aurelia/layouts/topic/row/default.php', 'agora/layoutsets/dense/layouts/topic/row/default.php', 'agora/layoutsets/cards/layouts/topic/row/default.php'] as $file) {
            $source = Files::read('src/site/template/' . $file);
            $this->assertStringContainsString('COM_KUNENA_MYPOSTS', $source, $file);
            $this->assertStringContainsString('class="kfollowed"', $source, $file);
        }
    }
}
