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
 * A multilingual site: the search box inside a topic of another language than the page found nothing. The general search still finds the topics
 * of the language of the page only. (The code is read: Joomla remembers for the whole run whether a site has more languages.)
 */
final class SearchModelTopicLanguageTest extends UnitTestCase
{
    public function testTheSearchInATopicLooksInEveryLanguage(): void
    {
        $code = Files::read('src/site/src/Model/SearchModel.php');

        $this->assertMatchesRegularExpression('/if \(\$this->getState\(\'query\.ids\'\) \|\| \$this->getState\(\'query\.topic_id\'\)\) \{\s*\$params\[\'language\'\] = \'all\';\s*\}/', $code);
        $this->assertSame(1, substr_count($code, "'language'"));
    }
}
