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

namespace Kunena\Tests\Unit\Component\Site\Service;

use Joomla\CMS\Factory;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Site\Service\Router;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The router also reads the parent categories before the category (forum/main-forum/welcome-mat/subcategory2).
 */
final class RouterTest extends UnitTestCase
{
    use LoadsRoute;

    public const array SEF_VIEWS = ['' => 1, 'home' => 1, 'category' => 1, 'topic' => 1];

    // The stock "Category list" menu item
    private const array MENU_LIST = ['view' => 'category', 'layout' => 'list', 'catid' => 0];

    private mixed $saved = null;

    private Router $router;

    private ?Container $savedContainer = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        // First: loading the helper of the categories reads them.
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);
        $this->savedContainer = EmptyDatabase::install();
        $this->loadRoute();
        $this->saved          = KunenaCategoryHelper::$_instances;

        // main-forum (1) > welcome-mat (2) > subcategory2 (3); other (4) is under main-forum.
        KunenaCategoryHelper::$_instances = [
            1 => self::category(1, 0, 'main-forum'),
            2 => self::category(2, 1, 'welcome-mat'),
            3 => self::category(3, 2, 'subcategory2'),
            4 => self::category(4, 1, 'other'),
        ];

        $this->router = new class () extends Router {
            public array $aliases = [
                'main-forum'   => ['catid' => 1, 'view' => 'category'],
                'welcome-mat'  => ['catid' => 2, 'view' => 'category'],
                'subcategory2' => ['catid' => 3, 'view' => 'category'],
                'other'        => ['catid' => 4, 'view' => 'category'],
            ];

            public int $lookups = 0;

            public function __construct()
            {
            }

            public function segments(array $segments, array $vars): array
            {
                return $this->parseSegments($segments, $vars);
            }

            // Loading KunenaRoute starts the application, which the tests do not have.
            protected function getSefViews(): array
            {
                return RouterTest::SEF_VIEWS;
            }

            protected function resolveAlias(string $alias): array
            {
                $this->lookups++;

                return $this->aliases[$alias] ?? [];
            }
        };
    }

    protected function tearDown(): void
    {
        KunenaCategoryHelper::$_instances = $this->saved;
        Factory::$container               = $this->savedContainer;
    }

    private static function category(int $id, int $parent, string $alias): KunenaCategory
    {
        return self::bare(KunenaCategory::class, ['id' => $id, 'parentid' => $parent, 'alias' => $alias]);
    }

    private function parse(array $segments, array $vars = ['view' => '']): array
    {
        return $this->router->segments($segments, $vars);
    }

    private function isDescendant(int $catid, int $ancestor): bool
    {
        return self::invoke($this->router, 'isDescendantCategory', $catid, $ancestor);
    }

    public function testTheSefViewsOfTheTestAreThoseOfKunenaRoute(): void
    {
        $this->assertStringContainsString(
            "public static array \$sefviews = ['' => 1, 'home' => 1, 'category' => 1, 'topic' => 1];",
            Files::read('src/libraries/kunena/src/Route/KunenaRoute.php'),
        );
    }

    public function testTheChainOpensTheDeepestCategory(): void
    {
        $vars = $this->parse(['main-forum', 'welcome-mat', 'subcategory2']);

        $this->assertSame(['catid' => 3, 'view' => 'category'], $vars);
    }

    public function testTheChainFollowedByATopicOpensTheTopic(): void
    {
        $long  = $this->parse(['main-forum', 'welcome-mat', 'subcategory2', '123-topicname']);
        $short = $this->parse(['subcategory2', '123-topicname']);

        $this->assertSame(['catid' => 3, 'view' => 'topic', 'id' => 123], $long);
        $this->assertSame(['catid' => 3, 'view' => 'topic', 'id' => 123], $short);
        $this->assertSame($short, $long);
    }

    public function testTheRestOfTheUrlAfterTheChainIsHandledAsBefore(): void
    {
        $this->assertSame(
            ['catid' => 3, 'view' => 'topic', 'id' => 123, 'layout' => 'reply', 'mesid' => 124],
            $this->parse(['main-forum', 'subcategory2', '123-topicname', 'reply', '124']),
        );
        $this->assertSame(['catid' => 3, 'view' => 'category', 'layout' => 'create'], $this->parse(['main-forum', 'subcategory2', 'create']));
    }

    public function testShortUrlsAreUnchanged(): void
    {
        $this->assertSame(['catid' => 3, 'view' => 'category'], $this->parse(['subcategory2']));
        $this->assertSame(['catid' => 3, 'view' => 'topic', 'id' => 123], $this->parse(['subcategory2', '123-topicname']));
        $this->assertSame(['catid' => 3, 'view' => 'category', 'layout' => 'create'], $this->parse(['subcategory2', 'create']));
        $this->assertSame(['catid' => 3, 'view' => 'topic', 'id' => 123, 'layout' => 'reply'], $this->parse(['subcategory2', '123-topicname', 'reply']));
    }

    public function testASiblingCategoryEndsTheChain(): void
    {
        $this->assertSame(['catid' => 2, 'view' => 'category', 'layout' => 'other'], $this->parse(['welcome-mat', 'other']));
    }

    public function testAnAncestorCategoryEndsTheChain(): void
    {
        $this->assertSame(['catid' => 3, 'view' => 'category', 'main' => 'forum'], $this->parse(['subcategory2', 'main-forum']));
    }

    public function testNoAliasIsLookedUpAfterTheChainEnded(): void
    {
        $this->assertSame(
            ['catid' => 1, 'view' => 'topic', 'id' => 123, 'welcome' => 'mat'],
            $this->parse(['main-forum', '123-topicname', 'welcome-mat']),
        );
        $this->assertSame(2, $this->router->lookups);
    }

    public function testAMenuItemWhichNamesAViewKeepsIt(): void
    {
        $vars = $this->parse(['main-forum', 'subcategory2'], ['view' => 'topic', 'layout' => 'create']);

        $this->assertSame(['catid' => 3, 'view' => 'topic', 'layout' => 'create'], $vars);
    }

    public function testAReplyUnderTheCategoryListMenuItemKeepsItsLayout(): void
    {
        $expected = ['catid' => 3, 'view' => 'topic', 'id' => 123, 'layout' => 'reply', 'mesid' => 124];

        $this->assertEquals($expected, $this->parse(['subcategory2', '123-topicname', 'reply', '124'], self::MENU_LIST));
        $this->assertEquals($expected, $this->parse(['3', '123-topicname', 'reply', '124'], self::MENU_LIST));
    }

    public function testATopicUnderTheCategoryListMenuItemDropsTheListLayout(): void
    {
        $expected = ['catid' => 3, 'view' => 'topic', 'id' => 123];

        $this->assertEquals($expected, $this->parse(['subcategory2', '123-topicname'], self::MENU_LIST));
        $this->assertEquals($expected, $this->parse(['3', '123-topicname'], self::MENU_LIST));
    }

    /**
     * The list is the page of the menu item, not of the category: with its layout the category showed the index of its children,
     * without its topics, on a site whose only menu item of the forum is the index.
     */
    public function testACategoryUnderTheCategoryListMenuItemDropsTheListLayout(): void
    {
        $expected = ['catid' => 3, 'view' => 'category'];

        $this->assertEquals($expected, $this->parse(['subcategory2'], self::MENU_LIST));
        $this->assertEquals($expected, $this->parse(['3'], self::MENU_LIST));
        $this->assertEquals($expected, $this->parse(['main-forum', 'subcategory2'], self::MENU_LIST));
        $this->assertEquals($expected + ['layout' => 'list'], $this->parse(['subcategory2', 'list'], self::MENU_LIST));
    }

    public function testACategoryUnderAnotherPageOfACategoryKeepsItsLayout(): void
    {
        $this->assertEquals(
            ['catid' => 3, 'view' => 'category', 'layout' => 'manage'],
            $this->parse(['subcategory2'], ['view' => 'category', 'layout' => 'manage']),
        );
    }

    public function testALayoutInTheUrlReplacesTheLayoutOfTheMenuItem(): void
    {
        $this->assertEquals(['catid' => 3, 'view' => 'category', 'layout' => 'create'], $this->parse(['subcategory2', 'create'], self::MENU_LIST));
        $this->assertEquals(['catid' => 3, 'view' => 'category', 'layout' => 'create'], $this->parse(['3', 'create'], self::MENU_LIST));
    }

    public function testOnlyTheFirstWordUnderTheCategoryListMenuItemIsTheLayout(): void
    {
        $expected = ['catid' => 3, 'view' => 'topic', 'id' => 123, 'layout' => 'reply', 'mesid' => 124];

        $this->assertEquals($expected, $this->parse(['subcategory2', '123-topicname', 'reply', 'extra', '124'], self::MENU_LIST));
        $this->assertEquals($expected, $this->parse(['3', '123-topicname', 'reply', 'extra', '124'], self::MENU_LIST));
    }

    public function testAViewInTheUrlDropsTheLayoutOfTheMenuItem(): void
    {
        $this->assertEquals(['catid' => 3, 'view' => 'topic'], $this->parse(['subcategory2', 'topic'], self::MENU_LIST));
        $this->assertEquals(['catid' => 3, 'view' => 'topic'], $this->parse(['3', 'topic'], self::MENU_LIST));
    }

    public function testAMenuItemWithAnIdResolvesNoAlias(): void
    {
        $this->parse(['main-forum', 'subcategory2'], ['view' => 'topic', 'id' => 5]);

        $this->assertSame(0, $this->router->lookups);
    }

    public function testDescendantCategories(): void
    {
        $this->assertTrue($this->isDescendant(3, 1));
        $this->assertTrue($this->isDescendant(3, 2));
        $this->assertFalse($this->isDescendant(4, 2));
        $this->assertFalse($this->isDescendant(1, 3));
        $this->assertFalse($this->isDescendant(3, 3));
    }

    public function testACycleOfParentsIsNoDescendant(): void
    {
        // 5 > 6 > 7 > 5
        KunenaCategoryHelper::$_instances[5] = self::category(5, 7, 'five');
        KunenaCategoryHelper::$_instances[6] = self::category(6, 5, 'six');
        KunenaCategoryHelper::$_instances[7] = self::category(7, 6, 'seven');

        $this->assertFalse($this->isDescendant(7, 5));
        $this->assertFalse($this->isDescendant(7, 1));
        $this->assertFalse($this->isDescendant(5, 5));
    }

    /**
     * An old link to a topic of a category which was deleted or merged: its alias is gone, and the number of the topic was taken for the
     * one of a category (the page of another category, or of the topic with the number of the message).
     */
    public function testTheNumberBehindTheAliasOfACategoryWhichIsGoneIsATopic(): void
    {
        foreach (['old-alias', 'oldalias'] as $alias) {
            $vars = $this->router->segments([$alias, '12-title'], ['view' => '']);
            $this->assertSame(['topic', 12, null, null], [$vars['view'], $vars['id'] ?? null, $vars['catid'] ?? null, $vars['mesid'] ?? null]);

            $vars = $this->router->segments([$alias, '12-title', '45'], ['view' => '']);
            $this->assertSame(['topic', 12, null, 45], [$vars['view'], $vars['id'] ?? null, $vars['catid'] ?? null, $vars['mesid'] ?? null]);
        }

        // With a category the numbers are what they were.
        $vars = $this->router->segments(['5-category', '12-title', '45'], ['view' => '']);
        $this->assertSame(['topic', 5, 12, 45], [$vars['view'], $vars['catid'], $vars['id'], $vars['mesid']]);
        $vars = $this->router->segments(['welcome-mat', '12-title'], ['view' => '']);
        $this->assertSame(['topic', 2, 12], [$vars['view'], $vars['catid'], $vars['id']]);
    }

    /**
     * The name of a page is no alias of a category which is gone: the address of a profile was the one of a topic.
     */
    public function testTheNumberBehindTheNameOfAPageIsNoTopic(): void
    {
        $vars = $this->router->segments(['user', '62-admin'], ['view' => '']);
        $this->assertSame(['user', 62, null], [$vars['view'], $vars['userid'] ?? null, $vars['id'] ?? null]);

        foreach (array_keys(KunenaRoute::$views) as $view) {
            if ($view !== 'topic') {
                $this->assertNotSame('topic', $this->router->segments([$view, '12-title'], ['view' => ''])['view'] === 'topic' && $view !== 'category' ? 'topic' : $view, $view);
            }
        }
    }

    /**
     * An old link whose category is deleted, with an alias which begins with the name of a page: the number of the topic was read as the one
     * of a category.
     */
    public function testAnOldAliasWhichBeginsWithTheNameOfAPageOpensTheTopic(): void
    {
        foreach (['user-guides', 'home-improvements', 'create-stuff'] as $alias) {
            $vars = $this->parse([$alias, '12-topic']);

            $this->assertSame(['topic', 12, null], [$vars['view'], $vars['id'] ?? null, $vars['catid'] ?? null], $alias);
        }

        $this->assertSame(62, $this->parse(['user', '62-name'])['userid'] ?? null);
    }

    /**
     * Below the menu item of a category the first number is a topic, so the id of another category has its name (as the router writes it).
     */
    public function testTheNamedIdOfACategoryBelowTheItemOfACategory(): void
    {
        $vars = $this->router->segments(['catid-7', '12-title', '45'], ['view' => 'category', 'catid' => 9]);
        $this->assertSame(['topic', 7, 12, 45], [$vars['view'], (int) $vars['catid'], $vars['id'], $vars['mesid']]);

        $vars = $this->router->segments(['catid-7'], ['view' => 'category', 'catid' => 9]);
        $this->assertSame(['category', 7, false], [$vars['view'], (int) $vars['catid'], isset($vars['id'])]);
    }
}
