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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The index of Aurelia gave every category the same four ids (kcat-icon, kcatcount, kcat-avatar, kcat-last): they are classes, as in
 * Agora. The button of the menu on small screens named an element which is not there (knav-offcanvas, a class), and its text was
 * English in every language.
 */
final class IndexAndMenuIdsTest extends UnitTestCase
{
    public static function templates(): array
    {
        return ['aurelia' => ['aurelia'], 'agora' => ['agora']];
    }

    #[DataProvider('templates')]
    public function testTheRowsOfTheIndexHaveNoFixedId(string $template): void
    {
        $layout = Files::read('src/site/template/' . $template . '/layouts/category/index/default.php');

        preg_match_all('/\sid="([^"<$]*)"/', $layout, $ids);

        $this->assertSame([], $ids[1], 'An id without the number of its category is there once for each category.');

        foreach (['kcat-icon', 'kcatcount', 'kcat-avatar', 'kcat-last'] as $class) {
            $this->assertMatchesRegularExpression('/class="(?:[^"]* )?' . $class . '(?: [^"]*)?"/', $layout);
        }
    }

    public function testTheStylesOfAureliaLookForTheClasses(): void
    {
        $this->assertStringContainsString("\n.kcat-avatar {", Files::read('src/site/template/aurelia/assets/scss/general.scss'));
        $this->assertStringContainsString("\n.kcat-icon svg,", Files::read('src/site/template/aurelia/assets/scss/icons.scss'));
    }

    #[DataProvider('templates')]
    public function testTheButtonOfTheMenuNamesTheMenu(string $template): void
    {
        $layout = Files::read('src/site/template/' . $template . '/layouts/widget/menubar/default.php');

        $this->assertSame(1, preg_match('/<button class="navbar-toggler"[^>]* aria-controls="([^"]+)"/', $layout, $button));
        $this->assertStringContainsString(' id="' . $button[1] . '"', $layout);
        $this->assertDoesNotMatchRegularExpression('/aria-label="[A-Za-z]/', $layout, 'The texts for screen readers are language keys.');
    }
}
