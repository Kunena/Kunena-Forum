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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The id of a video with its provider is an id: a path or a query took the frame of the post to another page of the provider.
 * (The tag needs the template of the site: its code is read.)
 */
class KunenaBBCodeVideoIdTest extends UnitTestCase
{
    public function testOnlyAnIdGoesIntoTheAddress(): void
    {
        $code = Files::read('src/libraries/kunena/src/BBCode/KunenaBBCode.php');

        $this->assertSame(1, preg_match('/\} elseif \(!preg_match\(\'(.+?)\', \$content\)\) \{/', $code, $match));
        $this->assertLessThan(strpos($code, "str_replace('%vcode%'"), strpos($code, $match[0]));

        foreach (['dQw4w9WgXcQ' => 1, '76979871' => 1, 'a_b-c' => 1, '../../other' => 0, '1?x=y' => 0, "1\n" => 0, '' => 0] as $id => $valid) {
            $this->assertSame($valid, preg_match($match[1], (string) $id), (string) $id);
        }
    }
}
