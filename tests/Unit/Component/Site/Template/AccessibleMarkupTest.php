<?php

/**
 * Kunena Component
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Component\Site\Template;

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The markup of the layouts for the keyboard and for screen readers. A positive tabindex took the fields of the editor and of the login
 * before everything else on the page, several pages had no main heading, and the selects of the category form had their text in the
 * table cell next to them without a label.
 */
final class AccessibleMarkupTest extends UnitTestCase
{
    public function testTheKeyboardFollowsTheOrderOfThePage(): void
    {
        $count = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/template'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $count++;
                $this->assertDoesNotMatchRegularExpression('/\btabindex="[1-9]/', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }

        $this->assertGreaterThan(200, $count);
    }

    #[DataProvider('pagesWithAMainHeading')]
    public function testThePageHasAMainHeading(string $layout): void
    {
        $this->assertSame(1, preg_match_all('/<h1\b/', Files::read('src/site/template/' . $layout . '/default.php')));
    }

    public static function pagesWithAMainHeading(): array
    {
        return [
            'announcements'             => ['aurelia/layouts/announcement/listing'],
            'announcement'              => ['aurelia/layouts/announcement/item'],
            'announcement form'         => ['aurelia/layouts/announcement/edit'],
            'announcement form (Agora)' => ['agora/layouts/announcement/edit'],
            'profile form'              => ['aurelia/layouts/user/edit'],
            'category form'             => ['aurelia/layouts/category/manage'],
        ];
    }

    public function testEveryListOfTheCategoryFormHasALabel(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/category/manage/default.php');

        preg_match_all('~<td[^>]*>((?:(?!</td>).)*)</td>\s*<td[^>]*><\?php echo \$this->lists\[\'(\w+)\'\]; \?></td>~s', $source, $rows, PREG_SET_ORDER);
        $this->assertGreaterThan(10, \count($rows));

        foreach ($rows as [, $text, $list]) {
            $this->assertStringContainsString('<label for="', $text, $list);
        }
    }

    /** The id of the field of an access level is in the HTML which the integration made. */
    public function testTheLabelOfAnAccessFieldIsForItsField(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/category/manage/default.php');

        $this->assertSame(1, preg_match("/preg_match\('(.+?)', \(string\) \\\$accessinput\['input'\]/", $source, $found));
        $this->assertSame(1, preg_match($found[1], '<div id="wrapper"><select name="access" id="access_1" class="x">', $field));
        $this->assertSame('access_1', $field[1]);
        $this->assertDoesNotMatchRegularExpression($found[1], '<select name="access" data-id="no">');
    }

    public function testTheTableOfTheIndexNamesItsColumns(): void
    {
        $this->assertMatchesRegularExpression(
            '~<thead class="visually-hidden">.*<th scope="col"~s',
            Files::read('src/site/template/agora/layouts/category/index/default.php'),
        );
    }
    /**
     * "More" and "Less" of the author box were texts with a click: no keyboard and no screen reader could use them.
     */
    public function testMoreAndLessOfTheAuthorBoxAreButtonsWhichSayWhetherTheDetailsAreOpen(): void
    {
        $code = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/user/profile/default.php');

        $this->assertStringNotContainsString('<span class="heading', $code);
        $this->assertMatchesRegularExpression('/<button type="button" class="heading [^"]*heading-less[^"]*" aria-expanded="true" hidden /', $code);
        $this->assertMatchesRegularExpression('/<button type="button" class="heading [^"]*" aria-expanded="false" data-bs/', $code);
    }
    public function testTheMenuOfSmallScreensHasAName(): void
    {
        foreach (['agora', 'aurelia'] as $template) {
            $code = (string) file_get_contents(\dirname(__DIR__, 5) . "/src/site/template/$template/layouts/widget/menubar/default.php");

            $this->assertMatchesRegularExpression('/id="offcanvasKunena"[^>]*tabindex="-1"[^>]*aria-labelledby="offcanvasKunenaLabel"/', $code, $template);
            $this->assertStringContainsString('<h5 class="offcanvas-title" id="offcanvasKunenaLabel">', $code, $template);
        }
    }

    /**
     * A click on "Remember me", on an icon or between the fields closed the login menu: Bootstrap keeps a menu open for a click on a field only.
     */
    public function testAClickInTheLoginMenuKeepsItOpen(): void
    {
        foreach (['desktop', 'mobile'] as $layout) {
            $code = (string) file_get_contents(\dirname(__DIR__, 5) . "/src/site/template/aurelia/layouts/widget/login/login/$layout.php");

            $this->assertStringContainsString('data-bs-auto-close="outside"', $code, $layout);
        }
    }
}
