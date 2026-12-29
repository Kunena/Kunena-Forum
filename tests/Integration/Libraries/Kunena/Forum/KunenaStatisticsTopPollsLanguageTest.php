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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Kunena\Forum\Libraries\Forum\KunenaStatistics;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The top polls on a multilingual site are those of the language of the page and of all languages, as the top topics beside them: the
 * polls of the other languages were in the list.
 */
class KunenaStatisticsTopPollsLanguageTest extends ControllerTestCase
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
}
