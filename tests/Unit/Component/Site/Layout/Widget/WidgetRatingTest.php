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

namespace Kunena\Tests\Unit\Component\Site\Layout\Widget;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Site\Layout\Widget\WidgetRating;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The rows of the topic lists gave the rating widget the number of reviews of their topic: one query for each row, also when the
 * ratings are off and the widget shows nothing (20 queries more on a page of a category). The widget asks for it when it shows
 * the stars (RatingReviewCountTest reads the layouts).
 */
final class WidgetRatingTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    private function widget(?KunenaTopic $topic, mixed $reviewCount = null): WidgetRating
    {
        return self::bare(WidgetRating::class, ['topic' => $topic, 'reviewCount' => $reviewCount]);
    }

    public function testTheTopicIsAskedOnceWhenTheStarsNeedTheNumber(): void
    {
        $topic = $this->createMock(KunenaTopic::class);
        $topic->expects($this->once())->method('getReviewCount')->willReturn(3);

        $widget = $this->widget($topic);

        $this->assertSame(3, $widget->getReviewCount());
        $this->assertSame(3, $widget->getReviewCount());
    }

    public function testANumberGivenByTheCallerIsUsed(): void
    {
        $topic = $this->createMock(KunenaTopic::class);
        $topic->expects($this->never())->method('getReviewCount');

        $this->assertSame(5, $this->widget($topic, 5)->getReviewCount());
    }

    public function testNoTopicHasNoReview(): void
    {
        $this->assertSame(0, $this->widget(null)->getReviewCount());
    }
}
