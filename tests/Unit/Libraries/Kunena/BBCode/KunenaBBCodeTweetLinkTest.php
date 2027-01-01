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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The links of a tweet (the addresses of its text and of its videos in the answer of X) are put into the href of a link. Only a check
 * of "http" at the start was made, and the address of a video had none: any other address of the answer was a link as it came
 * (javascript:, a quote which closed the attribute). An address is now http or https, and escaped.
 */
final class KunenaBBCodeTweetLinkTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);
    }

    public static function addresses(): array
    {
        return [
            'a link of X'                   => ['https://t.co/AbC123', 'https://t.co/AbC123'],
            'http'                          => ['http://example.com/a?b=1&c=2', 'http://example.com/a?b=1&amp;c=2'],
            'without a scheme'              => ['t.co/AbC123', 'https://t.co/AbC123'],
            'a script'                      => ['javascript:alert(1)', 'https://javascript:alert(1)'],
            'a script which starts as http' => ['httpjavascript:alert(1)', 'https://httpjavascript:alert(1)'],
            'a quote'                       => ['https://t.co/a" onmouseover="alert(1)', 'https://t.co/a&quot; onmouseover=&quot;alert(1)'],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheAddressOfALinkOfATweet(string $url, string $expected): void
    {
        $this->assertSame($expected, self::invoke(KunenaBBCodeLibrary::class, 'tweetLink', $url));
    }
}
