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

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The vote for the option which the user has chosen already: it took one of his votes, and the waiting time started again.
 */
final class TopicControllerSameVoteTest extends ControllerTestCase
{
    private const int AUTHOR = 10;

    private const int VOTER = 20;

    protected array $settings = ['pollEnabled' => 1, 'pollAllowVoteOne' => 0, 'pollNbVotesByUser' => 3, 'pollTimeBtVotes' => '00:00:00'];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->user(self::AUTHOR);
        $this->user(self::VOTER);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowPolls = 1')->execute();
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'poll_id' => 1, 'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR, 'language' => '*']);
        $this->insertRow('#__kunena_polls', ['id' => 1, 'title' => 'Poll', 'threadid' => 1, 'polltimetolive' => '2099-01-01 00:00:00']);
        $this->insertRow('#__kunena_polls_options', ['id' => 1, 'pollid' => 1, 'text' => 'One', 'votes' => 0]);
        $this->insertRow('#__kunena_polls_options', ['id' => 2, 'pollid' => 1, 'text' => 'Two', 'votes' => 0]);
    }

    public function testTheSameOptionTakesNoVote(): void
    {
        // The option, the votes of the user after it, and the votes of the options.
        foreach ([[1, 1, [1 => 1, 2 => 0]], [1, 1, [1 => 1, 2 => 0]], [2, 2, [1 => 0, 2 => 1]], [2, 2, [1 => 0, 2 => 1]]] as [$option, $votes, $options]) {
            $this->runTask('vote', self::VOTER, ['id' => 1, 'kpollradio' => $option], 'post', 'site');

            $this->assertSame('success', $this->messages[0][1] ?? null, json_encode($this->messages));
            $this->assertSame([self::VOTER => $votes], $this->column('#__kunena_polls_users', 'votes', '1', 'userid'));
            $this->assertSame($options, $this->column('#__kunena_polls_options', 'votes'));
        }
    }
    /**
     * The number of the option could not be stored: the vote is not there either, and the next one counts. The voter was told that he voted,
     * and his vote was never counted.
     */
    #[TestWith([1])]
    #[TestWith([2])]
    public function testAVoteWhichWasNotCountedCanBeGivenAgain(int $option): void
    {
        $driver          = FailingQueryDriver::install($this->getDBDriver());
        $driver->pattern = '/UPDATE `#__kunena_polls_options`/';

        foreach ([0, 1] as $votes) {
            $this->runTask('vote', self::VOTER, ['id' => 1, 'kpollradio' => $option], 'post', 'site');
            $this->assertSame($votes ? [self::VOTER => 1] : [], $this->column('#__kunena_polls_users', 'votes', '1', 'userid'));
            $this->assertSame($votes, $this->column('#__kunena_polls_options', 'votes')[$option]);
        }
    }
}
