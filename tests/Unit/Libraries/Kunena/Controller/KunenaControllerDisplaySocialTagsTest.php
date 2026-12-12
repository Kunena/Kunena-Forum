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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Joomla\CMS\Document\HtmlDocument;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A display controller of the tests: the methods of the head of the page without a request.
 */
class SocialTagsDisplay extends KunenaControllerDisplay
{
    protected function display()
    {
        return null;
    }
}

/**
 * The option "Open Graph and X card tags" of the configuration: off, the page gets none of these tags (og:, twitter:, article:,
 * profile:), from setSocialMetaData() or from setMetaData(), and keeps its other meta tags.
 */
class KunenaControllerDisplaySocialTagsTest extends UnitTestCase
{
    private ?KunenaConfig $saved = null;

    private ReflectionProperty $instance;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->instance = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->saved    = $this->instance->getValue();
    }

    protected function tearDown(): void
    {
        if (isset($this->instance)) {
            $this->instance->setValue(null, $this->saved);
        }
    }

    private function head(int $socialMetaTags): HtmlDocument
    {
        $this->instance->setValue(null, $this->bare(KunenaConfig::class, ['config' => ['socialMetaTags' => $socialMetaTags]]));

        $document   = new HtmlDocument();
        $controller = $this->bare(SocialTagsDisplay::class, ['document' => $document]);

        $this->invoke($controller, 'setSocialMetaData', ['type' => 'article', 'url' => 'https://forum.test/t', 'title' => 'A topic', 'image' => 'https://forum.test/a.png']);
        $this->invoke($controller, 'setMetaData', 'og:locale', 'en_GB', 'property');
        $this->invoke($controller, 'setMetaData', 'robots', 'index, follow');

        return $document;
    }

    public function testTheTagsWhenTheOptionIsOn(): void
    {
        $document = $this->head(1);

        $this->assertSame('A topic', $document->getMetaData('og:title', 'property'));
        $this->assertSame('article', $document->getMetaData('og:type', 'property'));
        $this->assertSame('en_GB', $document->getMetaData('og:locale', 'property'));
        $this->assertSame('summary', $document->getMetaData('twitter:card'));
        $this->assertSame('https://forum.test/a.png', $document->getMetaData('twitter:image'));
        $this->assertSame('index, follow', $document->getMetaData('robots'));
    }

    public function testNoTagWhenTheOptionIsOff(): void
    {
        $document = $this->head(0);

        foreach ([['og:title', 'property'], ['og:type', 'property'], ['og:locale', 'property'], ['twitter:card', 'name'], ['twitter:image', 'name']] as [$name, $attribute]) {
            $this->assertSame('', (string) $document->getMetaData($name, $attribute), $name);
        }

        $this->assertSame('index, follow', $document->getMetaData('robots'));
    }
}
