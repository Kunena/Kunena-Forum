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
 * The form of the search starts a new search at its first result: its field "Start" had the start of the page of results which was shown, so
 * a search from page 2 began at result 21, or found nothing. (The layout needs a whole site: its code is read.)
 */
final class SearchFormStartTest extends UnitTestCase
{
    public function testANewSearchStartsAtTheFirstResult(): void
    {
        foreach (['aurelia', 'agora'] as $template) {
            $layout = Files::read('src/site/template/' . $template . '/layouts/search/form/default.php');

            $this->assertMatchesRegularExpression('/<input id="klimitstart" type="text" name="limitstart"[^>]* value="0"/', $layout, $template);
        }
    }

    /**
     * The list with the number of results has a line of its own: beside the field its text ("Show 15 Search Results") was cut off at every width.
     */
    public function testTheListWithTheNumberOfResultsHasItsOwnLine(): void
    {
        $this->assertMatchesRegularExpression('/<div class="col-12">\s*<label for="limit"/', Files::read('src/site/template/aurelia/layouts/search/form/default.php'));
        $this->assertMatchesRegularExpression('/\.agora-search-pair \{[^}]*grid-template-columns: minmax\(0, 1fr\);/', Files::read('src/site/template/agora/assets/scss/search.scss'));
    }
}
