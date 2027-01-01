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
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use ReflectionProperty;

/**
 * [video type=...] with the id of a video: the id went into the address of the player as it was, escaped only. A path (../) or a
 * query took the frame of the post to another page of the provider's site.
 */
final class KunenaBBCodeVideoTypeTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);

        foreach ([[KunenaConfig::class, 'instance'], [KunenaTemplate::class, '_instances'], [Factory::class, 'application']] as [$class, $name]) {
            $property      = new ReflectionProperty($class, $name);
            $this->saved[] = [$property, $property->getValue()];
        }

        $config = self::bare(KunenaConfig::class, ['config' => ['template' => 'aurelia', 'debug' => 0]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn(new Input([]));
        Factory::$application = $app;

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('isHmvc')->willReturn(false);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    private function show(string $type, string $content): string
    {
        $parser          = self::bare(KunenaBBCode::class);
        $parser->context = null;
        $parser->parent  = (object) [];
        $library         = self::bare(KunenaBBCodeLibrary::class, ['templateParams' => new Registry()]);

        return (string) $library->DoVideo($parser, BBCode::BBCODE_OUTPUT, 'video', null, ['type' => $type], $content);
    }

    public function testTheIdOfAVideoIsEmbedded(): void
    {
        $this->assertStringContainsString('src="https://player.vimeo.com/video/123456?color=ff0179"', $this->show('vimeo', '123456'));
        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', $this->show('youtube', 'dQw4w9WgXcQ'));
    }

    public function testAnotherTextIsNoPartOfTheAddressOfThePlayer(): void
    {
        foreach (['../../anything?x=1#', 'abc/def', '123?autoplay=1'] as $content) {
            $html = $this->show('vimeo', $content);

            $this->assertStringNotContainsString('<iframe', $html, $content);
        }
    }
}
