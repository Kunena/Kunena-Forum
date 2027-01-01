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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Tools\KunenaBrokenLinks as B;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Broken links in posts" finds the links of a post and reads the answers; it never asks an address of a private
 * network.
 */
final class KunenaBrokenLinksTest extends UnitTestCase
{
    public function testTheLinksOfAPost(): void
    {
        $text = 'See [url=https://a.example/page]this[/url], [b]https://b.example/x?y=1[/b]. Also [Kunena](https://c.example/) '
            . 'and <a href="http://d.example/">d</a> and https://a.example/page again.';

        $this->assertSame(['https://a.example/page', 'https://b.example/x?y=1', 'https://c.example/', 'http://d.example/'], B::extract($text));
        $this->assertSame([], B::extract('No link, only www.example.org and ftp://files.example'));
    }

    /**
     * The address of a page with a part in brackets (Wikipedia) was cut at the bracket, and the tool said that the link is broken.
     */
    public function testAnAddressWithAPartInBracketsIsWhole(): void
    {
        $page = 'https://en.example/wiki/Joomla_(software)';

        $this->assertSame([$page], B::extract("[url]{$page}[/url]"));
        $this->assertSame([$page, 'https://en.example/a_(b)_c'], B::extract("See ({$page}), [x]({$page}) or https://en.example/a_(b)_c."));
        $this->assertSame(['https://en.example/a'], B::extract('(https://en.example/a) (see https://en.example/a).'));
        // Thousands of brackets in one post do not lose its other links.
        $this->assertSame([$page], B::extract('https://a.example/' . str_repeat('(a)', 20000) . ' ' . $page));
    }

    public function testWhatAnAnswerSays(): void
    {
        $this->assertSame(B::OK, B::verdict(200));
        $this->assertSame(B::OK, B::verdict(301));
        $this->assertSame(B::BROKEN, B::verdict(404));
        $this->assertSame(B::BROKEN, B::verdict(410));
        $this->assertSame(B::BROKEN, B::verdict(B::NO_HOST));
        $this->assertSame(B::UNSURE, B::verdict(403));
        $this->assertSame(B::UNSURE, B::verdict(503));
        $this->assertSame(B::UNSURE, B::verdict(0));
        $this->assertSame(B::SKIPPED, B::verdict(B::NOT_READ));
    }

    /**
     * No request into the network of the server: a private address, the server itself, a port which is no web port.
     */
    public function testAnAddressOfThePrivateNetworkIsNotRead(): void
    {
        $this->assertSame(B::NOT_READ, B::status('http://127.0.0.1/admin'));
        $this->assertSame(B::NOT_READ, B::status('http://192.168.1.1/'));
        $this->assertSame(B::NOT_READ, B::status('http://[::1]/'));
        $this->assertSame(B::NOT_READ, B::status('http://169.254.169.254/latest/meta-data/'));
        $this->assertSame(B::NOT_READ, B::status('https://8.8.8.8:22/'));
        $this->assertSame(B::NOT_READ, B::status('file:///etc/passwd'));
        $this->assertSame(B::NOT_READ, B::status('http://user:pass@8.8.8.8/'));
    }

    /**
     * The marks of Markdown and the full stop of Japanese came along with the address, which the site then did not know.
     */
    public function testTheMarksAroundAnAddressAreNoPartOfIt(): void
    {
        $page = 'https://a.example/page';

        foreach (["**{$page}**", "~~{$page}~~", "`{$page}`", "***{$page}***.", "{$page}。", "（{$page}）", "「{$page}」"] as $text) {
            $this->assertSame([$page], B::extract($text), $text);
        }

        $this->assertSame(['https://a.example/ü*b'], B::extract('https://a.example/ü*b'));
    }

    /**
     * The answers are in the temporary folder, which Joomla has in the folder of the site: everybody could read the links of all the posts, the
     * hidden ones too, in a file with a known name. The name has a part which only the site knows, and the file of before is deleted.
     */
    public function testNobodyCanGuessTheFileOfTheAnswers(): void
    {
        $this->requireJoomla();

        $folder = sys_get_temp_dir() . '/kunena-links-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $before      = Factory::$application;
        $application = $this->createStub(CMSApplication::class);
        $secret      = 'one';
        $application->method('get')->willReturnCallback(static function ($name, $default = null) use (&$secret, $folder) {
            return ['secret' => $secret, 'tmp_path' => $folder][$name] ?? $default;
        });
        Factory::$application = $application;

        try {
            file_put_contents($folder . '/kunena-link-check.json', '{}');
            self::invoke(B::class, 'writeResults', ['https://a.example/' => ['code' => 200, 'checked' => 5]]);
            $files = array_map(basename(...), glob($folder . '/*') ?: []);

            $this->assertCount(1, $files);
            $this->assertMatchesRegularExpression('/^kunena-link-check-[0-9a-f]{32}\.json$/', $files[0]);
            $this->assertSame(['https://a.example/' => ['code' => 200, 'checked' => 5]], self::invoke(B::class, 'readResults'));

            $secret = 'two';
            $this->assertSame([], self::invoke(B::class, 'readResults'), 'Another site has another name.');

            $secret = 'one';
            file_put_contents($folder . '/kunena-link-check.json', '{}');
            B::resetOnSite();
            $this->assertSame([], glob($folder . '/*') ?: []);
        } finally {
            Factory::$application = $before;
            array_map(unlink(...), glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }
}
