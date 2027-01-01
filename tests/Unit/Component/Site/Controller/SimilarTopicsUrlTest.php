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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The addresses of the similar topics (the suggestions under the subject of a new topic) are not escaped for HTML: the answer is
 * JSON, and the script puts the address in the link as it is. On a site without SEF addresses it had "&amp;view=topic&amp;id=",
 * and the link opened the index of the forum instead of the topic. (The task needs a whole site: its code is read.)
 */
final class SimilarTopicsUrlTest extends UnitTestCase
{
    public function testTheAddressIsNotEscapedForHtml(): void
    {
        $source = Files::read('src/site/src/Controllers/TopicController.php');

        $this->assertStringContainsString("'url'      => \$topic->getUrl(null, false),", $source);
        $this->assertStringNotContainsString("'url'      => \$topic->getUrl(),", $source);
    }
}
