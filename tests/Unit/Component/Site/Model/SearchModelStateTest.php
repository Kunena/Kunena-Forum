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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The options of the search survive the way from the form to the page of the results (the form is posted, the results are an
 * address with the values which are not the defaults):
 * - the search box of a topic sends ids[]=<topic>: the value was made a number, a list is 1, and the topic 1 was searched;
 * - "Search in subcategories" unchecked is not sent: it was read as 1, and could not be turned off;
 * - "last year" was left out of the address as a default (365) while the page read the period of the settings.
 * (The state of the model needs a whole site: its code is read.)
 */
final class SearchModelStateTest extends UnitTestCase
{
    private function source(): string
    {
        return str_replace("\r\n", "\n", Files::read('src/site/src/Model/SearchModel.php'));
    }

    public function testTheIdsOfTheSearchOfATopicAreAList(): void
    {
        $source = $this->source();

        $this->assertStringNotContainsString("explode(' ', (int) \$value)", $source);
        $this->assertStringContainsString("\$value = Factory::getApplication()->getInput()->get('ids', '0', 'raw');", $source);
    }

    public function testAnUncheckedBoxOfSubcategoriesIsNo(): void
    {
        $source = $this->source();

        $this->assertStringContainsString("getInt('childforums', \$posted ? 0 : 1)", $source);
        $this->assertStringContainsString("'childforums'  => 1,", $source);
    }

    public function testThePeriodOfTheAddressIsTheDefaultOfTheSettings(): void
    {
        $source = $this->source();

        $this->assertStringContainsString("'searchdate'   => (string) \$this->config->searchTime,", $source);
        $this->assertStringContainsString("getString('searchdate', \$this->config->searchTime)", $source);
    }

    /**
     * The pagination says the page in which the chosen result is: the list begins at the start of that page too.
     */
    public function testTheListBeginsAtTheStartOfAPage(): void
    {
        $this->assertMatchesRegularExpression('/setState\(\'list\.start\', \$start - \$start % max\(1, \(int\) \$value\)\)/', $this->source());
    }

    /**
     * "I <3 this", "List<String>": the filter for a text took the "<" away, with what stood behind it. The layouts escape the words.
     */
    public function testTheWordsAreSearchedAsTheyWereTyped(): void
    {
        $this->assertStringContainsString("getInput()->get('query', '', 'raw')", $this->source());

        foreach (['agora', 'aurelia'] as $template) {
            foreach (['form', 'results'] as $layout) {
                $code = Files::read("src/site/template/$template/layouts/search/$layout/default.php");
                preg_match_all('/<\\?php echo [^?]*state->get\\(\'searchwords\'\\)[^?]*\\?>/', $code, $shown);

                $this->assertNotEmpty($shown[0], "$template $layout");

                foreach ($shown[0] as $echo) {
                    $this->assertStringContainsString("\$this->escape(\$this->state->get('searchwords'))", $echo);
                }
            }
        }
    }
}
