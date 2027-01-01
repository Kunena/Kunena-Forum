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

/**
 * The layouts Cards and Dense tell in words that a topic waits for approval, is deleted or moved: a moderator saw it as any other topic,
 * and Dense called a deleted one "Open".
 */
final class LayoutSetTopicStateTest extends UnitTestCase
{
    public function testTheStateOfTheTopicIsTold(): void
    {
        foreach (['cards', 'dense'] as $set) {
            $code = Files::read('src/site/template/agora/layoutsets/' . $set . '/layouts/topic/row/default.php');

            foreach (['COM_KUNENA_MESSAGE_ADMINISTRATION', 'COM_KUNENA_LABELS_DELETED', 'COM_KUNENA_LABELS_MOVED'] as $text) {
                $this->assertStringContainsString("Text::_('" . $text . "')", $code, $set);
            }
        }
    }
}
