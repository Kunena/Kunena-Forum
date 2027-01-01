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

namespace Kunena\Tests\Unit\Libraries\Kunena\Language;

use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A list of topics on a multilingual site has only the topics of the language of the page. An empty one said "There are no topics to
 * display", without a word on the topics of the other languages.
 */
final class KunenaMultilanguageAllLanguagesUrlTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    public function testTheOtherFiltersStay(): void
    {
        $this->assertSame(
            'http://localhost/nl/forum/recent?sel=720&fq=test&flang=all',
            KunenaMultilanguage::getAllLanguagesUrl('http://localhost/nl/forum/recent?sel=720&fq=test&start=20&limitstart=20'),
        );
        $this->assertSame('http://localhost/recent?flang=all', KunenaMultilanguage::getAllLanguagesUrl('http://localhost/recent?flang=nl-NL'));
    }

    public function testAListOfAllLanguagesHasNoLink(): void
    {
        $this->assertSame('', KunenaMultilanguage::getAllLanguagesUrl('http://localhost/recent?flang=all'));
    }

    /**
     * The layouts need a whole site: their code is read.
     */
    public function testTheEmptyListsHaveTheHint(): void
    {
        foreach (['agora/layouts/topic/list', 'aurelia/layouts/topic/list', 'aurelia/layouts/category/item'] as $layout) {
            $this->assertStringContainsString(
                "\$this->subLayout('Topic/List')->setLayout('languages')",
                Files::read('src/site/template/' . $layout . '/default.php'),
                $layout,
            );
        }
    }

    /**
     * The lists of a profile keep the language of the page: the link did nothing there.
     */
    public function testTheListsOfAProfileHaveNoHint(): void
    {
        foreach (['agora', 'aurelia'] as $template) {
            $this->assertStringContainsString(
                "\$this->embedded ? '' : \$this->subLayout('Topic/List')->setLayout('languages')",
                Files::read('src/site/template/' . $template . '/layouts/topic/list/default.php'),
                $template,
            );
        }
    }
}
