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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;

/**
 * The options "Show Video/X/Ebay button" of the template, set to No: the videos, tweets and items which were in the posts already were gone,
 * without a word. They are links then, and nothing is embedded.
 */
final class KunenaBBCodeMediaButtonOffTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);

        foreach ([[KunenaConfig::class, 'instance'], [KunenaTemplate::class, '_instances'], [Factory::class, 'application'], [Factory::class, 'language']] as [$class, $name]) {
            $property      = new ReflectionProperty($class, $name);
            $this->saved[] = [$property, $property->getValue()];
        }

        $config = self::bare(KunenaConfig::class, ['config' => ['template' => 'aurelia', 'debug' => 0, 'ebayAffiliateId' => '', 'ebayLanguage' => 0]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn(new Input([]));
        Factory::$application = $app;
        Factory::$language    = $this->createStub(Language::class);

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('isHmvc')->willReturn(true);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    #[TestWith(['DoVideo', 'https://www.youtube.com/watch?v=abc123DEF45', 'https://www.youtube.com/watch?v=abc123DEF45'])]
    #[TestWith(['DoTweet', '1234567890123456789', 'https://x.com/kunena/status/1234567890123456789'])]
    #[TestWith(['DoEbay', '123456789012', 'https://www.ebay.com/itm/123456789012'])]
    public function testThePostKeepsALink(string $method, string $content, string $address): void
    {
        $library = self::bare(KunenaBBCodeLibrary::class, ['templateParams' => new Registry(['Video' => '0', 'X_Social' => '0', 'Ebay' => '0'])]);
        $html    = (string) $library->{$method}((object) ['parent' => (object) []], BBCode::BBCODE_OUTPUT, 'tag', '', [], $content);

        $this->assertStringContainsString('href="' . $address . '"', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    /**
     * An old post with some videos was over "Max Links" when the button was turned off. An address which is no video is still counted.
     */
    #[TestWith(['DoVideo', 'https://www.youtube.com/watch?v=abc123DEF45', true])]
    #[TestWith(['DoVideo', 'https://youtu.be/abc123DEF45', true])]
    #[TestWith(['DoVideo', 'https://vimeo.com/123456', true])]
    #[TestWith(['DoVideo', 'https://spam.example/1', false])]
    #[TestWith(['DoVideo', 'https://youtube.example/watch?v=abc123DEF45', false])]
    #[TestWith(['DoTweet', '1234567890123456789', true])]
    #[TestWith(['DoEbay', '123456789012', true])]
    public function testOnlyTheLinkOfARealVideoOrItemIsMarked(string $method, string $content, bool $marked): void
    {
        $library = self::bare(KunenaBBCodeLibrary::class, ['templateParams' => new Registry(['Video' => '0', 'X_Social' => '0', 'Ebay' => '0'])]);
        $html    = (string) $library->{$method}((object) ['parent' => (object) []], BBCode::BBCODE_OUTPUT, 'tag', '', [], $content);

        $this->assertStringContainsString('<a ', $html);
        $this->assertSame($marked, str_contains($html, '<a data-kunena-media href='), $html);
    }
}
