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

use Kunena\Tests\Unit\UnitTestCase;
use KunenaScssPhp\ScssPhp\Compiler;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A title which is one long word (the address of a page) is broken in the headings, the lists and the path at the bottom of the
 * page: the page scrolled sideways, on a phone and on a desktop.
 */
final class LongTitlesWrapTest extends UnitTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function templates(): array
    {
        return [
            'agora'   => ['agora'],
            'aurelia' => ['aurelia'],
        ];
    }

    #[DataProvider('templates')]
    public function testALongWordIsBrokenInTheTitles(string $template): void
    {
        if (!class_exists(Compiler::class)) {
            require_once \dirname(__DIR__, 5) . '/src/libraries/kunena/External/autoload.php';
        }

        $file = \dirname(__DIR__, 5) . '/src/site/template/' . $template . '/assets/scss/' . $template . '.scss';
        $scss = new Compiler();
        $scss->addImportPath(\dirname($file));
        $css = $scss->compileString((string) file_get_contents($file), $file)->getCss();
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);

        // The styles of Aurelia are in the style sheet of Agora too.
        preg_match_all('/([^{}]+)\{[^{}]*overflow-wrap:\s*anywhere/', $css, $rules);
        $selectors = array_map(trim(...), explode(',', implode(',', $rules[1])));

        foreach (['h1', 'h2', '.breadcrumb-item', '.topictitle', '.ktopic-category', '.kmsg', '#poll-results td'] as $selector) {
            $this->assertContains('#kunena.layout ' . $selector, $selectors);
        }

        $this->assertMatchesRegularExpression('/#kunena\.layout \{[^{}]*overflow-wrap:\s*break-word/', $css);
    }

    /**
     * The results of a poll on a tablet: the bar took two thirds of the table, so a short answer was broken inside its word ("Gree/n") and "0 %" had
     * two lines.
     */
    public function testTheAnswersOfAPollHaveRoomBesideTheBar(): void
    {
        $layout = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/topic/poll/results/default.php');

        $this->assertStringContainsString('<td class="col-md-5">', $layout);
        $this->assertMatchesRegularExpression('/<td class="text-nowrap">\s*<\?php echo \$percentage; \?>%/', $layout);
    }

    /**
     * The forum jump beside a column of the site template: a third of the forum cut off its first text, "Board Categories".
     */
    public function testTheForumJumpHasRoomForItsText(): void
    {
        $this->assertStringContainsString('selector col-12 col-sm-6 col-lg-5', (string) file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/widget/forumjump/default.php'));
    }
}
