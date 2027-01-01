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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\MVC\Model\State;
use Kunena\Forum\Administrator\Model\RanksModel;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The search of Kunena > Ranks finds the title which the list shows. The ranks of a new forum have a language key as their title: the
 * search looked in the keys, so "Administrator" found nothing, and "sample" found all of them.
 */
final class RanksModelSearchTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const array TEXTS = [
        'COM_KUNENA_SAMPLEDATA_RANK1'      => 'New Member',
        'COM_KUNENA_SAMPLEDATA_RANK2'      => 'Junior Member',
        'COM_KUNENA_SAMPLEDATA_RANK_ADMIN' => 'Администратор',
    ];

    private ?Language $language = null;

    private bool $replaced = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => self::TEXTS[$key] ?? $key);

        $this->language    = Factory::$language;
        $this->replaced    = true;
        Factory::$language = $language;

        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_ranks')->execute();
        $this->insertRows('#__kunena_ranks', [
            ['rankId' => 1, 'rankTitle' => 'COM_KUNENA_SAMPLEDATA_RANK1', 'rankMin' => 0, 'rankSpecial' => 0],
            ['rankId' => 2, 'rankTitle' => 'COM_KUNENA_SAMPLEDATA_RANK2', 'rankMin' => 20, 'rankSpecial' => 0],
            ['rankId' => 7, 'rankTitle' => 'COM_KUNENA_SAMPLEDATA_RANK_ADMIN', 'rankMin' => 0, 'rankSpecial' => 1],
            ['rankId' => 11, 'rankTitle' => 'Café member 100%', 'rankMin' => 0, 'rankSpecial' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->replaced) {
            Factory::$language = $this->language;
        }

        parent::tearDown();
    }

    public static function searches(): array
    {
        return [
            'the text of a language key'         => ['Junior', [2]],
            'in small letters'                   => ['junior mem', [2]],
            'small letters which are not ASCII'  => ['администратор', [7]],
            'translated and own titles together' => ['member', [1, 2, 11]],
            'an own title without its accent'    => ['cafe', [11]],
            'a percent sign is no wildcard'      => ['%', [11]],
            'the key, which nobody sees'         => ['SAMPLEDATA', []],
            'nothing with this text'             => ['Nobody', []],
            'no search'                          => ['', [1, 2, 7, 11]],
        ];
    }

    #[DataProvider('searches')]
    public function testTheSearchFindsTheTitlesOfTheList(string $search, array $expected): void
    {
        $this->assertSame($expected, $this->find(['filter.search' => $search]));
    }

    public function testTheOtherFiltersStayWithTheSearch(): void
    {
        $this->assertSame([11], $this->find(['filter.search' => 'member', 'filter.rankSpecial' => '1']));
    }

    private function find(array $filters): array
    {
        $model = (new ReflectionClass(RanksModel::class))->newInstanceWithoutConstructor();
        $model->setDatabase($this->getDBDriver());

        (new ReflectionProperty(RanksModel::class, 'state'))->setValue($model, new State());
        (new ReflectionProperty(RanksModel::class, '__state_set'))->setValue($model, true);

        foreach ($filters as $name => $value) {
            $model->setState($name, $value);
        }

        $query = (new ReflectionMethod(RanksModel::class, 'getListQuery'))->invoke($model);

        return array_map(intval(...), $this->getDBDriver()->setQuery($query)->loadColumn());
    }

    /**
     * "Minimum post count" 20 left out the rank which begins at 20.
     */
    public function testTheFilterOfTheMinimumHasTheRankOfThatNumber(): void
    {
        $this->assertSame([2], $this->find(['filter.rankMin' => '20']));
    }
    /**
     * The order of the titles as they are shown: the ranks of a new forum were in the order of their language keys.
     */
    public function testTheTitlesAreSortedAsTheListShowsThem(): void
    {
        $this->assertSame([11, 2, 1, 7], $this->find(['list.ordering' => 'rankTitle', 'list.direction' => 'asc']));
        $this->assertSame([7, 1, 2, 11], $this->find(['list.ordering' => 'rankTitle', 'list.direction' => 'desc']));
    }
}
