<?php

/**
 * Kunena Unit Tests
 *
 * @package       Kunena.UnitTest
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Libraries\Kunena\Route;

use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Joomla gives the variables of the menu item to a request without friendly addresses (view=topic&id=9&Itemid=<index> got
 * layout=list): a topic under the index was a 404, and a category had no topics.
 */
#[CoversClass(KunenaRoute::class)]
final class KunenaRouteInheritedVariablesTest extends UnitTestCase
{
    private const array INDEX = ['option' => 'com_kunena', 'view' => 'category', 'layout' => 'list'];

    private const array MINE = ['option' => 'com_kunena', 'view' => 'topics', 'layout' => 'user', 'mode' => 'default'];

    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    public static function requests(): array
    {
        return [
            'the page of the menu item'        => [self::INDEX, ['Itemid' => '5'], []],
            'the view of the menu item'        => [self::INDEX, ['view' => 'category', 'Itemid' => '5'], []],
            'friendly addresses'               => [self::INDEX, [], []],
            'a topic under the index'          => [self::INDEX, ['view' => 'topic', 'catid' => '2', 'id' => '9'], ['layout']],
            'a category under the index'       => [self::INDEX, ['view' => 'category', 'catid' => '2'], ['layout']],
            'no category under the index'      => [self::INDEX, ['view' => 'category', 'catid' => '0'], []],
            'a profile under the index'        => [self::INDEX, ['view' => 'user', 'userid' => '7'], ['layout']],
            'a layout in the address'          => [self::INDEX, ['view' => 'topic', 'id' => '9', 'layout' => 'reply'], []],
            'the search under the own topics'  => [self::MINE, ['view' => 'search'], ['layout', 'mode']],
            'a mode of the own topics'         => [self::MINE, ['view' => 'topics', 'mode' => 'posted'], []],
            'the topics of another user'       => [self::MINE, ['view' => 'topics', 'mode' => 'posted', 'userid' => '7'], []],
            'the category of the menu item'    => [self::INDEX + ['catid' => '2'], ['view' => 'category', 'catid' => '2'], []],
            'a list in place of a word'        => [self::INDEX, ['view' => ['topic']], []],
            'a menu item of another component' => [['option' => 'com_content', 'view' => 'article', 'id' => '1'], ['view' => 'topic'], []],
        ];
    }

    #[DataProvider('requests')]
    public function testTheVariablesOfTheMenuItemWhichAreNotOfThePage(array $menuQuery, array $get, array $expected): void
    {
        $this->assertSame($expected, KunenaRoute::inheritedVariables($menuQuery, $get));
    }
}
