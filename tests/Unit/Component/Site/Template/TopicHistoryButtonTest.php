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
 * The "X" which folds the history of the topic under the reply form was no button: it could not be reached with the keyboard.
 */
final class TopicHistoryButtonTest extends UnitTestCase
{
    public function testTheHistoryIsFoldedByAButton(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/edit/history/default.php');

        $this->assertDoesNotMatchRegularExpression('/<(?:div|span)[^>]*data-bs-toggle/', $source);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*data-bs-target="#history"\s+aria-controls="history"/', $source);
    }

    /**
     * After more than 20 edits the oldest versions are deleted: a later text was shown as the "Original version" of the author. (The page needs a site:
     * its code is read.)
     */
    public function testALaterVersionIsNotTheOriginalOne(): void
    {
        $this->assertStringContainsString('if ($count && $count < KunenaMessageHistory::MAX_VERSIONS) {', Files::read('src/site/src/Controller/Topic/History/TopicHistoryDisplay.php'));
    }
    /**
     * A paragraph ends at the first quote, list or table of a post: the rest of the post was outside of it and lost its look.
     */
    public function testAPostIsNotInAParagraph(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/edit/history/default.php');

        $this->assertDoesNotMatchRegularExpression('/<p\b[^>]*><\?php echo[^\n]*parseBBCode/', $source);
        $this->assertMatchesRegularExpression('/<div class="kmsg"><\?php echo[^\n]*parseBBCode[^\n]*<\/div>/', $source);
    }
}
