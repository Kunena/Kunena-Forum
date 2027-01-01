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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use RuntimeException;

/**
 * The stars of a locked topic are refused with the reason: it was "Forbidden".
 */
final class TopicControllerRateLockedTest extends ControllerTestCase
{
    private const int MEMBER = 20;

    protected array $settings = ['ratingEnabled' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheReasonIsTold(): void
    {
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'locked' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'last_post_id' => 1, 'last_post_time' => 1000,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('COM_KUNENA_POST_ERROR_TOPIC_LOCKED');
        $this->runTask('setrate', self::MEMBER, ['starid' => 4, 'topic_id' => 1], 'get', 'site');
    }
}
