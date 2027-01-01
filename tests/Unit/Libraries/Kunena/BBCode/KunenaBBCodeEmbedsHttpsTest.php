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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The player of YouTube and the images of a tweet are loaded in the page: they chose http or https by Uri::isSSL(). Behind a proxy
 * which ends the https (a CDN, a load balancer) Joomla sees http while the visitor has https, and the browser blocked the http
 * player and images (mixed content). The HTML of a tweet is also cached by its id alone: the first request chose the scheme for
 * every visitor. Both services serve https, which works in an http page too. (They need a whole site and a request to X: the code
 * is read.)
 */
final class KunenaBBCodeEmbedsHttpsTest extends UnitTestCase
{
    private const string BBCODE = 'src/libraries/kunena/src/BBCode/KunenaBBCode.php';

    public function testThePlayerOfYoutubeIsAlwaysLoadedOverHttps(): void
    {
        $source = Files::read(self::BBCODE);

        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/', $source);
        $this->assertStringNotContainsString('http://www.youtube-nocookie.com', $source);
    }

    public function testTheImagesOfATweetAreAlwaysLoadedOverHttps(): void
    {
        $source = Files::read(self::BBCODE);

        $this->assertStringNotContainsString('isSSL()', $source, 'The scheme of the request chooses nothing in the parser');
        $this->assertDoesNotMatchRegularExpression('/->media_url\b(?!_https)/', $source);
        $this->assertStringContainsString('$tweet_data->user->profile_image_url = $tweet_data->user->profile_image_url_https ?? ', $source);
    }
}
