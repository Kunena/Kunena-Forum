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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * What a topic brings along when it is merged into another one.
 */
final class KunenaTopicMergeKeepsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    /**
     * Two topics of two posts: 1 (posts 1, 2) and 5 (posts 5, 6). The answers are the accepted answers of the topics.
     */
    private function merge(int $answer = 0, int $targetAnswer = 0): void
    {
        foreach ([1 => $targetAnswer, 5 => $answer] as $id => $answerId) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => 0, 'posts' => 2, 'answer_id' => $answerId, 'language' => '*',
                'first_post_id' => $id, 'first_post_time' => 1000 * $id, 'last_post_id' => $id + 1, 'last_post_time' => 1000 * $id + 1,
            ]);

            foreach ([$id, $id + 1] as $mesid) {
                $this->insertRow('#__kunena_messages', [
                    'id'   => $mesid, 'parent' => $mesid - $id ? $id : 0, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => 0, 'name' => 'Guest', 'subject' => "Topic $id",
                    'time' => 1000 * $id + $mesid - $id, 'hold' => 0, 'ip' => '',
                ]);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $mesid, 'message' => 'Message']);
            }
        }

        $this->runTask('post', 0, [], 'wrong', 'site');
        KunenaTopicHelper::get(5)->move(KunenaTopicHelper::get(1));
        $this->assertSame([1 => 4], array_map(intval(...), array_intersect_key($this->column('#__kunena_topics', 'posts'), [1 => 1])));
    }

    public function testTheRatings(): void
    {
        foreach ([[1, 50, 1], [5, 50, 5], [5, 51, 4], [5, 52, 4]] as [$topic, $userid, $rate]) {
            $this->insertRow('#__kunena_rate', ['topic_id' => $topic, 'userid' => $userid, 'rate' => $rate, 'time' => '2026-01-01 00:00:00']);
        }

        $this->merge();

        $rows = array_map(static fn (array $row): array => array_map(intval(...), array_values($row)), $this->fetchAll('SELECT topic_id, userid, rate FROM #__kunena_rate ORDER BY userid'));
        $this->assertSame([[1, 50, 1], [1, 51, 4], [1, 52, 4]], $rows);
        $this->assertSame(3, (int) $this->column('#__kunena_topics', 'rating')[1]);
    }

    /**
     * The target has the number of an answer which was deleted for good.
     */
    public function testTheAnswerWhenTheOneOfTheTargetIsGone(): void
    {
        $this->merge(6, 99);

        $this->assertSame(6, (int) $this->column('#__kunena_topics', 'answer_id')[1]);
    }

    public function testTheTargetKeepsItsOwnAnswer(): void
    {
        $this->merge(6, 2);

        $this->assertSame(2, (int) $this->column('#__kunena_topics', 'answer_id')[1]);
    }
}
