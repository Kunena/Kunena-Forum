<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SoundcloudTagXssTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', realpath(__DIR__ . '/../../../src/libraries/kunena'));
        }

        require_once KPATH_FRAMEWORK . '/src/BBCode/KunenaBBCode.php';
    }

    private function parser(bool $minimal): KunenaBBCode
    {
        $parser  = (new \ReflectionClass(KunenaBBCode::class))->newInstanceWithoutConstructor();
        $library = (new \ReflectionClass(KunenaBBCodeLibrary::class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod(BBCode::class, '__construct'))->invoke($parser, $library);
        $parser->parent = (object) ['forceMinimal' => $minimal];
        $parser->setEnableSmileys(false);
        $parser->setDetectURLs(false);

        return $parser;
    }

    private function document(string $html): \DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $dom      = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    public function testTagCannotInjectAnIframeAttribute(): void
    {
        $url     = 'https://soundcloud.com/" onload="alert(1)&x=1';
        $dom     = $this->document($this->parser(false)->parse('[soundcloud]' . $url . '[/soundcloud]'));
        $iframes = $dom->getElementsByTagName('iframe');

        $this->assertSame(1, $iframes->length);
        $iframe = $iframes->item(0);
        $this->assertFalse($iframe->hasAttribute('onload'));
        $this->assertSame('https://w.soundcloud.com/player/?url=' . $url . '&auto_play=false&visual=true', $iframe->getAttribute('src'));
    }

    public function testMinimalTagEscapesHrefAndLinkText(): void
    {
        $url   = 'https://soundcloud.com/" onmouseover="alert(1)<img src=x>&x=1';
        $dom   = $this->document($this->parser(true)->parse('[soundcloud]' . $url . '[/soundcloud]'));
        $links = $dom->getElementsByTagName('a');

        $this->assertSame(1, $links->length);
        $link = $links->item(0);
        $this->assertFalse($link->hasAttribute('onmouseover'));
        $this->assertSame($url, $link->getAttribute('href'));
        $this->assertSame($url, $link->textContent);
        $this->assertSame(0, $dom->getElementsByTagName('img')->length);
    }

    #[DataProvider('renderModes')]
    public function testHandlerEscapesRawContent(bool $minimal): void
    {
        $url     = 'https://soundcloud.com/" onload="alert(1)&x=1';
        $library = (new \ReflectionClass(KunenaBBCodeLibrary::class))->newInstanceWithoutConstructor();
        $bbcode  = (object) ['parent' => (object) ['forceMinimal' => $minimal]];
        $html    = $library->DoSoundcloud($bbcode, BBCode::BBCODE_OUTPUT, 'soundcloud', null, [], $url);
        $dom     = $this->document($html);
        $nodes   = $dom->getElementsByTagName($minimal ? 'a' : 'iframe');

        $this->assertSame(1, $nodes->length);
        $node = $nodes->item(0);
        $this->assertFalse($node->hasAttribute('onload'));
        $this->assertSame(
            $minimal ? $url : 'https://w.soundcloud.com/player/?url=' . $url . '&auto_play=false&visual=true',
            $node->getAttribute($minimal ? 'href' : 'src')
        );
    }

    public function testMinimalHandlerEscapesRawMarkup(): void
    {
        $url     = 'https://soundcloud.com/<img src=x onerror=alert(1)>';
        $library = (new \ReflectionClass(KunenaBBCodeLibrary::class))->newInstanceWithoutConstructor();
        $bbcode  = (object) ['parent' => (object) ['forceMinimal' => true]];
        $dom     = $this->document($library->DoSoundcloud($bbcode, BBCode::BBCODE_OUTPUT, 'soundcloud', null, [], $url));

        $this->assertSame(0, $dom->getElementsByTagName('img')->length);
        $this->assertSame($url, $dom->getElementsByTagName('a')->item(0)->textContent);
    }

    public static function renderModes(): array
    {
        return ['iframe' => [false], 'minimal' => [true]];
    }

    public static function unsafeLinks(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'control character in scheme' => ["java\tscript:alert(1)"],
            'data' => ['data:text/html,<script>alert(1)</script>'],
        ];
    }

    #[DataProvider('unsafeLinks')]
    public function testMinimalTagDoesNotLinkUnsafeSchemes(string $content): void
    {
        $dom = $this->document($this->parser(true)->parse('[soundcloud]' . $content . '[/soundcloud]'));

        $this->assertSame(0, $dom->getElementsByTagName('a')->length);
        $this->assertSame(0, $dom->getElementsByTagName('script')->length);
        $this->assertSame($content, $dom->getElementsByTagName('body')->item(0)->textContent);
    }

    public function testNormalTagPreservesValidSoundcloudUrl(): void
    {
        $url  = 'https://soundcloud.com/artist/track?foo=1&bar=2';
        $dom  = $this->document($this->parser(false)->parse('[soundcloud]' . $url . '[/soundcloud]'));

        $this->assertSame(
            'https://w.soundcloud.com/player/?url=' . $url . '&auto_play=false&visual=true',
            $dom->getElementsByTagName('iframe')->item(0)->getAttribute('src')
        );
    }
}
