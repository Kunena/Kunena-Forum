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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The links of the social websites of a profile:
 * - a value which is the address copied from the website: only its path was put in the address of the website, which doubled the
 *   part of the address in it (https://www.linkedin.com/in/in/joe) or lost a name in the host (https://.blogspot.com/);
 * - Bluesky: the profiles are at https://bsky.app/profile/<handle>, the link was https://bsky.app/<handle>, a page which is not.
 */
final class KunenaUserSocialsHrefTest extends UnitTestCase
{
    public static function values(): array
    {
        return [
            'a name'                         => ['https://www.linkedin.com/in/##VALUE##', 'johndoe', 'https://www.linkedin.com/in/johndoe'],
            'the address of the profile'     => ['https://www.linkedin.com/in/##VALUE##', 'https://www.linkedin.com/in/johndoe', 'https://www.linkedin.com/in/johndoe'],
            'the address with a slash'       => ['https://www.linkedin.com/in/##VALUE##', 'https://linkedin.com/in/johndoe/', 'https://www.linkedin.com/in/johndoe'],
            'a company'                      => ['https://www.linkedin.com/company/##VALUE##', 'https://www.linkedin.com/company/acme', 'https://www.linkedin.com/company/acme'],
            'Reddit'                         => ['https://www.reddit.com/user/##VALUE##', 'https://www.reddit.com/user/joe', 'https://www.reddit.com/user/joe'],
            'a name in the host'             => ['https://##VALUE##.blogspot.com/', 'https://joe.blogspot.com/', 'https://joe.blogspot.com/'],
            'a name for the host'            => ['https://##VALUE##.blogspot.com/', 'joe', 'https://joe.blogspot.com/'],
            // A value in the host is a name of the host only: the profile chose the website of the link (evil.example/x?.blogspot.com).
            'a host in the value'            => ['https://##VALUE##.blogspot.com/', 'evil.example/x?', 'https://evilexamplex.blogspot.com/'],
            'an address of another host'     => ['https://##VALUE##.blogspot.com/', 'https://evil.example/a.blogspot.com', 'https://evilexamplea.blogspot.com/'],
            'Threads with an @'              => ['https://www.threads.net/@##VALUE##', '@joe', 'https://www.threads.net/@joe'],
            'another address of the website' => ['https://x.com/##VALUE##', 'https://twitter.com/joe', 'https://x.com/joe'],
            // The address as it is often typed, without https://, and the one of a country or of the mobile website.
            'an address without https'       => ['https://x.com/##VALUE##', 'x.com/joe', 'https://x.com/joe'],
            'with www, without https'        => ['https://www.linkedin.com/in/##VALUE##', 'www.linkedin.com/in/joe/', 'https://www.linkedin.com/in/joe'],
            'the website of a country'       => ['https://www.linkedin.com/in/##VALUE##', 'https://nl.linkedin.com/in/joe', 'https://www.linkedin.com/in/joe'],
            'the mobile website'             => ['https://www.facebook.com/##VALUE##', 'https://m.facebook.com/profile.php?id=12', 'https://www.facebook.com/profile.php?id=12'],
            'a name in the host, no https'   => ['https://##VALUE##.blogspot.com/', 'joe.blogspot.com', 'https://joe.blogspot.com/'],
            'a name with a dot'              => ['https://www.facebook.com/##VALUE##', 'joe.smith', 'https://www.facebook.com/joe.smith'],
            'another website with this name' => ['https://x.com/##VALUE##', 'https://notx.com/joe', 'https://x.com/joe'],
            'Twitter without https'          => ['https://x.com/##VALUE##', 'twitter.com/joe', 'https://x.com/joe'],
            'the mobile Twitter'             => ['https://x.com/##VALUE##', 'https://mobile.twitter.com/joe', 'https://x.com/joe'],
            'the new address of Threads'     => ['https://www.threads.net/@##VALUE##', 'threads.com/@joe', 'https://www.threads.net/@joe'],
            'the other address of Telegram'  => ['https://t.me/##VALUE##', 'telegram.me/joe', 'https://t.me/joe'],
            'the short address of Facebook'  => ['https://www.facebook.com/##VALUE##', 'https://fb.com/profile.php?id=12', 'https://www.facebook.com/profile.php?id=12'],
            'the short address on Reddit'    => ['https://www.reddit.com/user/##VALUE##', 'https://www.reddit.com/u/joe', 'https://www.reddit.com/user/joe'],
            'a YouTube handle keeps its @'   => ['https://www.youtube.com/##VALUE##', 'https://www.youtube.com/@joe', 'https://www.youtube.com/@joe'],
        ];
    }

    #[DataProvider('values')]
    public function testTheLinkOfTheValue(string $template, string $value, string $href): void
    {
        $this->assertSame($href, KunenaUserSocials::href($template, $value));
    }

    public function testTheLayoutUsesIt(): void
    {
        $layout = Files::read('src/site/template/aurelia/layouts/user/item/socials/default.php');

        $this->assertStringContainsString('KunenaUserSocials::href((string) $social->url, (string) $social->value)', $layout);
        $this->assertStringNotContainsString('parse_url(', $layout);
    }

    /**
     * The title of a website (a text of the admin) is escaped in the attribute of the link: a title with a quote broke it, and could
     * add an attribute (an event) to the link on every profile.
     */
    public function testTheTitleOfTheLinkIsEscaped(): void
    {
        $layout = Files::read('src/site/template/aurelia/layouts/user/item/socials/default.php');

        $this->assertStringContainsString("title=\"' . htmlspecialchars(Text::_(\$social->title), ENT_QUOTES, 'UTF-8') . '\">';", $layout);
        $this->assertStringNotContainsString("title=\"' . Text::_(\$social->title) . '\"", $layout);
    }

    public function testBlueskyLinksToTheProfile(): void
    {
        $providers = json_decode(KunenaUserSocials::getDefaultSocialsJson());

        $this->assertSame('https://bsky.app/profile/##VALUE##', $providers->bluesky_app->url);
    }
}
