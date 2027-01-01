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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Kunena\Forum\Libraries\Forum\KunenaStatistics;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The top polls on a multilingual site are those of the language of the page and of all languages, as the top topics beside them: the
 * polls of the other languages were in the list.
 */
final class KunenaStatisticsTopPollsLanguageTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return (new class () {
            public static array $polls = [];

            protected ?string $redirect = null;

            public function polls(): void
            {
                self::$polls = array_map(static fn (object $topic): int => (int) $topic->id, array_values((new KunenaStatistics())->loadTopPolls(5)));
            }

            public function lists(): void
            {
                $statistics                      = new KunenaStatistics();
                $statistics->showPopUserStats    = false;
                $statistics->showPopSubjectStats = false;
                $statistics->top                 = [];
                $statistics->loadTopicStats();
                $statistics->loadUserStats();
                self::$polls = [\count($statistics->top)];
            }
        })::class;
    }

    public function testThePollsOfTheOtherLanguagesAreLeftOut(): void
    {
        foreach ([1 => ['nl-NL', 9], 2 => ['en-GB', 5], 3 => ['*', 3]] as $id => [$language, $votes]) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => 0, 'posts' => 1, 'language' => $language, 'poll_id' => $id]);
            $this->insertRow('#__kunena_polls', ['id' => $id, 'title' => 'Poll', 'threadid' => $id]);
            $this->insertRow('#__kunena_polls_options', ['pollid' => $id, 'text' => 'Yes', 'votes' => $votes]);
        }

        $this->replace(KunenaMultilanguage::class, 'enabled', true);

        $this->runTask('polls', 0, [], '', 'site');

        $this->assertSame([2, 3], $this->controller()::$polls);
    }

    /**
     * The polls and the thank-yous are switched off: the statistics still had the lists of those from before.
     */
    public function testWhatIsSwitchedOffIsNoStatistic(): void
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');
        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getUserClasses')->willReturn(['kuser-']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(7);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*', 'poll_id' => 1]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 7, 'name' => 'x', 'subject' => 'Topic', 'hold' => 0, 'time' => 1000]);
        $this->insertRow('#__kunena_polls', ['id' => 1, 'title' => 'Poll', 'threadid' => 1]);
        $this->insertRow('#__kunena_polls_options', ['pollid' => 1, 'text' => 'Yes', 'votes' => 2]);
        $this->insertRow('#__kunena_thankyou', ['postid' => 1, 'userid' => 8, 'targetuserid' => 7, 'time' => '2026-01-01 00:00:00']);

        $this->setting(['showPopPollStats' => 1, 'showPopThankYouStats' => 1, 'pollEnabled' => 1, 'showThankYou' => 1]);
        $this->runTask('lists', 0, [], '', 'site');
        $this->assertSame([2], $this->controller()::$polls, 'premise: both lists');

        $this->setting(['showPopPollStats' => 1, 'showPopThankYouStats' => 1, 'pollEnabled' => 0, 'showThankYou' => 0]);
        $this->runTask('lists', 0, [], '', 'site');
        $this->assertSame([0], $this->controller()::$polls);
    }
}
