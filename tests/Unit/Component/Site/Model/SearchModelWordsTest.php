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

namespace Kunena\Tests\Unit\Component\Site\Model;

use Joomla\CMS\MVC\Model\State;
use Kunena\Forum\Site\Model\SearchModel;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The words of a search, and the day of "at a specific date".
 */
final class SearchModelWordsTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    public static function searches(): array
    {
        return [
            'two words with an apostrophe' => ["don't won't", ["don't", "won't"]],
            'French'                       => ["l'été d'accord", ["l'été", "d'accord"]],
            'a phrase in single quotes'    => ["'exact phrase' word", ['exact phrase', 'word']],
            'a phrase in double quotes'    => ['"two words" more', ['two words', 'more']],
            'a word and a phrase'          => ["it's 'a phrase'", ["it's", 'a phrase']],
            // A minus leaves the phrase out of the results: the minus was dropped, and the phrase was looked for.
            'a phrase with a minus'        => ['forum -"two words" -one', ['forum', '-two words', '-one']],
            // Quoted, the minus is no sign to leave the phrase out: the posts with it were the only ones not found.
            'a minus in the quotes'        => ['"-5 degrees" "--force"', ['5 degrees', 'force']],
            'a minus in a word'            => ['sub-"title"', ['sub-', 'title']],
            'a phrase of spaces'           => ["'   ' forum", ['forum']],
            'only spaces'                  => ["'   '", []],
            'commas'                       => ["forum,'b c',post", ['forum', 'b c', 'post']],
        ];
    }

    /**
     * An apostrophe in a word (l'été, don't) opened a phrase in single quotes: "don't won't" was searched as "don", "t won" and "t",
     * all of which a message must have, so the message with these words was not found.
     */
    #[DataProvider('searches')]
    public function testTheWordsOfASearch(string $search, array $words): void
    {
        $model = (new ReflectionClass(SearchModel::class))->newInstanceWithoutConstructor();
        $state = new State();
        $state->set('searchwords', $search);
        (new ReflectionProperty($model, 'state'))->setValue($model, $state);
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);

        $this->assertSame($words, $model->getSearchWords());
    }

    /**
     * The views are counted on the topics: the results were sorted by the views of the messages, which are always 0.
     */
    public function testTheViewsAreTheOnesOfTheTopic(): void
    {
        $model = (new ReflectionClass(SearchModel::class))->newInstanceWithoutConstructor();
        $state = new State();
        $state->set('query.sortby', 'views');
        $state->set('query.order', 'dec');
        (new ReflectionProperty($model, 'state'))->setValue($model, $state);
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);

        $order = (new ReflectionMethod($model, 'buildOrderBy'))->invoke($model);

        $this->assertStringNotContainsString('m.hits', $order);
        $this->assertStringContainsString('FROM #__kunena_topics WHERE id = m.thread) DESC', $order);
    }

    /**
     * The date of today gave the posts of the default period (the last year), not the posts of today. (The state needs a whole
     * site: the code is read.)
     */
    public function testTodayIsADayToSearch(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Model/SearchModel.php'));

        $this->assertStringNotContainsString("\$searchatdate == Factory::getDate()->format('Y-m-d')", $source);
        $this->assertStringContainsString('if (empty($searchatdate)) {', $source);
        // The whole day, from its midnight in the time zone of the user to the next one (it has 23 or 25 hours when the clock changes).
        $this->assertStringContainsString("\$time_end_day   = \$day->modify('+1 day')->toUnix();", $source);
        $this->assertStringContainsString('Factory::getDate($searchatdate, Factory::getApplication()->getIdentity()->getTimezone())', $source);
    }
}
