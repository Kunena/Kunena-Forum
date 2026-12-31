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

namespace Kunena\Tests\Unit\Topic;

use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\TestCase;

/**
 * The data of a topic for the search engines is JSON in a script tag: a name with </script> in it (from an import or a bridge) ended the tag.
 */
class StructuredDataTest extends TestCase
{
    public function testANameDoesNotEndTheScript(): void
    {
        $source = Files::read('src/site/src/Controller/Topic/Item/TopicItemDisplay.php');

        $this->assertSame(1, preg_match('~json_encode\(\$data, ([A-Z_ |]+)\), \'application/ld\+json\'~', $source, $match));

        $flags = array_sum(array_map('constant', explode(' | ', $match[1])));
        $name  = '</script><script>alert(1)</script> & <!--';
        $json  = json_encode(['name' => $name], $flags);

        $this->assertStringNotContainsString('<', $json);
        $this->assertSame($name, json_decode($json)->name);
    }
}
