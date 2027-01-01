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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaDuplicatePosts as D;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Duplicate posts" groups the messages with the same text (without BBCode, case and spaces), keeps the first of
 * each group, and never takes a short text for a duplicate.
 */
final class KunenaDuplicatePostsTest extends UnitTestCase
{
    private const string SPAM = 'Buy the best watches in our shop today, cheap and fast.';

    public function testTheTextIsComparedWithoutItsForm(): void
    {
        $this->assertSame(D::normalize(self::SPAM), D::normalize('[b]BUY the best   watches[/b] in our shop today, cheap and fast.'));
        $this->assertSame('', D::normalize('Thanks!'));
    }

    /**
     * The same words with the link of another week: the later posts were ticked for the trash.
     */
    public function testAnotherAddressBehindTheSameWordsIsAnotherText(): void
    {
        $post = static fn (int $week): string => "The results of this week are ready: [url=https://example.org/week-$week.pdf]download the results[/url]";

        $this->assertNotSame(D::normalize($post(12)), D::normalize($post(13)));
        $this->assertSame(D::normalize($post(12)), D::normalize('[b]' . $post(12) . '[/b]'));
        $this->assertSame('', D::normalize('[url=https://example.org/a/long/address/of/a/file.pdf]Here[/url]'));
    }

    public function testTheGroupsKeepTheFirstMessage(): void
    {
        $rows = [
            ['id' => 3, 'time' => 300, 'message' => self::SPAM],
            ['id' => 1, 'time' => 100, 'message' => self::SPAM],
            ['id' => 2, 'time' => 200, 'message' => 'Something else entirely, long enough to be compared.'],
            ['id' => 4, 'time' => 400, 'message' => strtoupper(self::SPAM)],
            ['id' => 5, 'time' => 500, 'message' => '+1'],
            ['id' => 6, 'time' => 600, 'message' => '+1'],
        ];

        $groups = D::groups($rows);

        $this->assertCount(1, $groups);
        $this->assertSame([1, 3, 4], array_column($groups[0], 'id'));
        $this->assertSame([3, 4], D::copies($groups));
    }

    public function testTheBiggestGroupComesFirst(): void
    {
        $other = 'Another message which was posted twice by mistake, sorry.';
        $rows  = [
            ['id' => 1, 'time' => 1, 'message' => $other],
            ['id' => 2, 'time' => 2, 'message' => $other],
            ['id' => 3, 'time' => 3, 'message' => self::SPAM],
            ['id' => 4, 'time' => 4, 'message' => self::SPAM],
            ['id' => 5, 'time' => 5, 'message' => self::SPAM],
        ];

        $this->assertSame([3, 4, 5], array_column(D::groups($rows)[0], 'id'));
    }

    /**
     * Two members who quote the same message and add a few words: their answers were ticked for the trash.
     */
    public function testShortAnswersToTheSameQuoteAreNoDuplicates(): void
    {
        $quote = '[quote="Jane" post=5][quote]An older text which is long enough.[/quote]' . self::SPAM . '[/quote]';

        $this->assertSame('', D::normalize($quote . ' +1'));
        $this->assertNotSame('', D::normalize($quote . ' ' . self::SPAM));
        $this->assertSame([], D::groups([['id' => 1, 'time' => 1, 'message' => $quote . ' +1'], ['id' => 2, 'time' => 2, 'message' => $quote . ' +1']]));
    }

    /**
     * Sent twice, and only the second one approved: the public message stays.
     */
    public function testThePublishedMessageStays(): void
    {
        $groups = D::groups([['id' => 1, 'time' => 1, 'hold' => 1, 'message' => self::SPAM], ['id' => 2, 'time' => 2, 'hold' => 0, 'message' => self::SPAM]]);

        $this->assertSame([1], D::copies($groups));
    }
}
