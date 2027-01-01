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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The forum jump offers the whole forum and chooses no first category: the page of a category gave its category as the parent of the
 * list, so its jump offered that category and its subcategories only; and every jump chose the first category of the forum (the
 * list chooses the first one when nothing is chosen), so "Go" without a choice jumped there. The page of a category chooses itself.
 * The page has only "Forum top" and the chosen category: the other options are loaded by forumjump.js (the whole forum was in
 * every page). (The pages need a whole site: their code is read.)
 */
final class ForumJumpListTest extends UnitTestCase
{
    private const string HELPER = 'src/site/src/Service/Html/Kunenaforum.php';

    public static function jumps(): array
    {
        return [
            'the page of a topic'    => ['src/site/src/Controller/Topic/Item/TopicItemDisplay.php', '0'],
            'the lists of topics'    => ['src/site/src/Controller/Topic/Listing/ListDisplay.php', '0'],
            'the page of a category' => ['src/site/src/Controller/Category/Index/CategoryIndexDisplay.php', '(int) $catid'],
        ];
    }

    #[DataProvider('jumps')]
    public function testEachPageHasTheJumpWithItsChoice(string $file, string $selected): void
    {
        $source = Files::read($file);

        $this->assertMatchesRegularExpression("/HTMLHelper::_\\(\\s*'kunenaforum\\.jumplist',\\s*" . preg_quote($selected, '/') . ',/', $source);
        $this->assertStringNotContainsString("'kunenaforum.categorylist', 'catid'", $source);
    }

    public function testTheOptionsAreTheWholeForumWithNoFirstCategoryChosen(): void
    {
        $source = Files::read(self::HELPER);

        $this->assertStringContainsString("self::categorylist('catid', 0, [], ['sections' => 1, 'catid' => 0, 'preselect' => false, 'return_options' => 1])", $source);
        // The list of the page: "Forum top", the chosen category when the user may read it, and the address of the options.
        $this->assertStringContainsString("\$category instanceof KunenaCategory && \$category->exists() && \$category->isAuthorised('read')", $source);
        $this->assertStringContainsString("task=jumpoptions&format=json", $source);
    }

    public function testTheOptionsAreGivenOnlyWhereTheForumShowsAPage(): void
    {
        $source = Files::read('src/site/src/Controllers/CategoryController.php');

        $this->assertSame(1, preg_match('/public function jumpoptions\(\): void\s*\{(.*?)\n    \}/s', $source, $m));
        $this->assertStringContainsString("(!\$config->boardOffline || \$me->isAdmin()) && (!\$config->regOnly || \$me->exists())", $m[1]);
        $this->assertStringContainsString('Kunenaforum::jumpOptions()', $m[1]);
    }

    public function testTheWidthOfTheListDoesNotDependOnItsOptions(): void
    {
        // The list of .fbs is as wide as its longest option: "Go" moved when the options were loaded. (Agora imports this file.)
        $this->assertMatchesRegularExpression(
            '/#jumpto \.selector > select \{\s*flex: 1 1 auto;\s*min-width: 0;\s*\}/',
            Files::read('src/site/template/aurelia/assets/scss/general.scss'),
        );
    }
}
