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

namespace Kunena\Tests\Unit\Libraries\Kunena\Icons;

use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The icons which are on a page more than once are defined once (a symbol) and each copy refers to it: the index of a forum with
 * 500 categories had the same folder icon 502 times.
 */
class KunenaSvgIconsSpriteTest extends UnitTestCase
{
    private const FOLDER = '<svg xmlns="http://www.w3.org/2000/svg" class="bi bi-folder" width="1em" height="1em" viewBox="0 0 20 20" fill="currentColor"><path d="M1 2h3"/></svg>';

    public function testTheCopiesOfAnIconReferToOneSymbol(): void
    {
        $html   = '<a>' . self::FOLDER . '</a><b>' . self::FOLDER . '</b><i>' . self::FOLDER . '</i>';
        $result = KunenaSvgIcons::sprite($html);

        $this->assertSame(1, substr_count($result, '<path d="M1 2h3"/>'));
        $this->assertSame(1, preg_match('/<symbol id="(ksvg-[0-9a-f]{12})" viewBox="0 0 20 20"><path d="M1 2h3"\/><\/symbol>/', $result, $symbol));

        // Each copy keeps its own attributes (size, class, colour) and refers to the symbol.
        $use = '<svg xmlns="http://www.w3.org/2000/svg" class="bi bi-folder" width="1em" height="1em" viewBox="0 0 20 20" fill="currentColor"><use href="#' . $symbol[1] . '"></use></svg>';
        $this->assertStringStartsWith('<a>' . $use . '</a><b>' . $use . '</b><i>' . $use . '</i>', $result);
        $this->assertStringEndsWith('</symbol></svg>', $result);
        $this->assertStringContainsString('style="display:none"', $result);
    }

    public function testAnIconWhichIsThereOnceStaysAsItIs(): void
    {
        $html = '<a>' . self::FOLDER . '</a>' . str_replace('M1 2h3', 'M5 6h7', self::FOLDER);

        $this->assertSame($html, KunenaSvgIcons::sprite($html));
        $this->assertSame('<p>No icons</p>', KunenaSvgIcons::sprite('<p>No icons</p>'));
    }

    public function testAnIconWithIdsDefinitionsOrATitleStaysAsItIs(): void
    {
        $icons = [
            '<svg viewBox="0 0 2 2"><defs><linearGradient id="g"/></defs><path fill="url(#g)" d="M0 0"/></svg>',
            '<svg viewBox="0 0 2 2"><title>Folder</title><path d="M0 0"/></svg>',
            '<svg id="logo" viewBox="0 0 2 2"><path d="M0 0"/></svg>',
            '<svg width="2" height="2"><path d="M0 0"/></svg>',
        ];

        foreach ($icons as $svg) {
            $html = $svg . $svg;

            $this->assertSame($html, KunenaSvgIcons::sprite($html), $svg);
        }
    }

    public function testOnlyAPageWhichIsOpenedAsAPageHasTheSymbols(): void
    {
        $this->assertTrue(KunenaSvgIcons::spritesPage('html', ''));

        // A part of a fetched page goes into the open page without the symbols at its end (topiclist.js, categorylist.js, modlog.js).
        $this->assertFalse(KunenaSvgIcons::spritesPage('html', 'XMLHttpRequest'));
        $this->assertFalse(KunenaSvgIcons::spritesPage('json', ''));
        $this->assertFalse(KunenaSvgIcons::spritesPage('feed', ''));
    }

    public function testTheDispatcherAsksBeforeItDefinesTheIcons(): void
    {
        $source = Files::read('src/site/src/Dispatcher/Dispatcher.php');

        $this->assertStringContainsString("KunenaSvgIcons::spritesPage(\$app->getDocument()->getType(), \$app->getInput()->server->getString('HTTP_X_REQUESTED_WITH', ''))", $source);
    }

    public function testTheScriptsWhichTakeAPartOfAFetchedPageSayItInTheirRequest(): void
    {
        foreach (['topiclist', 'categorylist', 'modlog'] as $script) {
            $source = Files::read("src/site/template/aurelia/assets/js/{$script}.js");

            $this->assertSame(substr_count($source, 'fetch('), substr_count($source, "'X-Requested-With': 'XMLHttpRequest'"), $script);
        }
    }
}
