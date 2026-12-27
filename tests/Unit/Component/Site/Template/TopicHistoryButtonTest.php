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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The "X" which folds the history of the topic under the reply form was no button: it could not be reached with the keyboard.
 */
class TopicHistoryButtonTest extends UnitTestCase
{
    public function testTheHistoryIsFoldedByAButton(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/edit/history/default.php');

        $this->assertDoesNotMatchRegularExpression('/<(?:div|span)[^>]*data-bs-toggle/', $source);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*data-bs-target="#history"\s+aria-controls="history"/', $source);
    }
}
