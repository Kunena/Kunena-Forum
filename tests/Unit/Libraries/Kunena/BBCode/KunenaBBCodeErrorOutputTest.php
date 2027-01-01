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
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use ReflectionProperty;
use Throwable;

/**
 * The error of a [map] without a place and of an [ebay] with a wrong item id is the output of the tag, in the post. It was printed
 * with echo from inside the parser: before the page, and into the JSON, raw and feed answers which have a post (they broke).
 */
final class KunenaBBCodeErrorOutputTest extends UnitTestCase
{
    private mixed $language;

    protected function setUp(): void
    {
        $this->requireJoomla();

        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }

        $this->language    = Factory::$language;
        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    public function testTheErrorOfAMapIsItsOutput(): void
    {
        $library = self::bare(KunenaBBCodeLibrary::class);
        $bbcode  = (object) ['autoLink_disable' => 0, 'parent' => (object) [], 'context' => ''];

        $this->expectOutputString('');

        $this->assertStringContainsString(
            'COM_KUNENA_LIB_BBCODE_MAP_ERROR_CITY_MISSING',
            (string) $library->DoMap($bbcode, BBCode::BBCODE_OUTPUT, 'map', null, [], '  '),
        );

        // The [ebay] (its handler needs the template of the site first: its code is read).
        $source = Files::read('src/libraries/kunena/src/BBCode/KunenaBBCode.php');

        $this->assertStringContainsString("return '<b>' . Text::_('COM_KUNENA_LIB_BBCODE_EBAY_ERROR_WRONG_ITEM_ID') . '</b>';", $source);
        $this->assertStringNotContainsString("echo '<b>' . Text::_('COM_KUNENA_LIB_BBCODE_EBAY_ERROR_WRONG_ITEM_ID')", $source);
    }

    /**
     * An e-mail has no scripts: a map is a link in it, not an empty box.
     */
    public function testAMapInAnEmailIsALink(): void
    {
        $application = $this->createStub(CMSApplication::class);
        $application->method('getDocument')->willReturn($this->createStub(HtmlDocument::class));
        $saved                = Factory::$application;
        Factory::$application = $application;

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('isHmvc')->willReturn(false);
        $instances = new ReflectionProperty(KunenaTemplate::class, '_instances');
        $config    = new ReflectionProperty(KunenaConfig::class, 'instance');
        $before    = [$instances->getValue(), $config->getValue()];
        $settings  = self::bare(KunenaConfig::class, ['config' => ['template' => 'aurelia', 'mapProvider' => 'osm']]);

        $instances->setValue(null, ['aurelia' => $template]);
        $config->setValue(null, $settings);

        $bbcode = $this->createStub(KunenaBBCode::class);
        $bbcode->method('UnHTMLEncode')->willReturnArgument(0);
        $bbcode->parent  = (object) [];
        $bbcode->context = 'subscription';

        try {
            $html = (string) self::bare(KunenaBBCodeLibrary::class)->DoMap($bbcode, BBCode::BBCODE_OUTPUT, 'map', null, [], 'Eindhoven');
        } catch (Throwable $error) {
            $html = 'The layout was searched: ' . $error->getMessage();
        } finally {
            Factory::$application = $saved;
            $instances->setValue(null, $before[0]);
            $config->setValue(null, $before[1]);
        }

        $this->assertMatchesRegularExpression('~^<a href="https://[^"]+Eindhoven[^"]*"[^>]*>Eindhoven</a>$~', $html);
    }
}
