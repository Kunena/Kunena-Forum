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

namespace Kunena\Tests\Unit\Libraries\Kunena\Email;

use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The digest can be made from its mail template of Joomla: the posts are one tag, their list is made by Kunena.
 */
final class KunenaDigestTemplateTest extends UnitTestCase
{
    public function testThePostsOfATopicAreEscapedInTheHtmlOnly(): void
    {
        $posts = [
            KunenaDigest::postItem('A <b>', '1 May', 'https://forum.example/?a=1&b=2', 'x < y', 'Read it'),
            KunenaDigest::postItem('Ben', '2 May', 'https://forum.example/2', '', 'Read it'),
        ];

        $list = KunenaDigest::topicList('Q & A', 'https://forum.example/?t=1&p=2', $posts);

        $this->assertStringContainsString('<a href="https://forum.example/?t=1&amp;p=2">Q &amp; A</a></h2><ul><li>', $list['html']);
        $this->assertStringContainsString('<strong>A &lt;b&gt;</strong> &middot; 1 May<br>x &lt; y <a href="https://forum.example/?a=1&amp;b=2">Read it</a></li>', $list['html']);
        $this->assertStringEndsWith('</ul>', $list['html']);
        $this->assertSame("\nQ & A\n- A <b>, 1 May\n  x < y\n  https://forum.example/?a=1&b=2\n- Ben, 2 May\n  https://forum.example/2\n", $list['text']);
    }

    /**
     * The tags which the digest fills are those of its template (the digest needs a whole site: its code is read).
     */
    public function testTheDigestFillsTheTagsOfItsTemplate(): void
    {
        $source = Files::read('src/libraries/kunena/src/Email/KunenaDigest.php');

        $this->assertStringContainsString("KunenaMailTemplate::isUsed('com_kunena.digest')", $source);
        $this->assertSame(1, preg_match('/\$values = \[(.*?)\n\s*\];/s', $source, $block));
        preg_match_all("/^\s*'(\w+)'\s*=>/m", $block[1], $filled);

        $this->assertSame(1, preg_match("/'com_kunena\.digest'.*?\"tags\":\[(.*?)\]/s", Files::read('src/admin/sql/updates/mysql/8.0.0-DEV.sql'), $row));
        $this->assertSame([], array_diff(json_decode('[' . $row[1] . ']'), $filled[1]));
    }
}
