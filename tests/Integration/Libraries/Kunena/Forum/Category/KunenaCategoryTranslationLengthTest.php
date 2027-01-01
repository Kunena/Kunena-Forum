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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Category;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryTranslation;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * A translated name longer than its column (TINYTEXT: 255 bytes, about 127 letters of a Cyrillic name) is cut, as the name of the
 * category is: the strict database refused it after the old translation of the language was deleted, so the language lost its
 * translation and the languages after it were not saved.
 */
final class KunenaCategoryTranslationLengthTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $savedContainer = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;

        // The strict mode of Joomla (its driver sets it for the sites; the tests run without it), which refuses a value too long.
        $driver->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer !== null) {
            Factory::$container = $this->savedContainer;
            $this->getDBDriver()->setQuery("SET SESSION sql_mode = '" . DBTestHelper::SQL_MODE . "'")->execute();
        }

        parent::tearDown();
    }

    public function testALongNameIsCutAndTheNextLanguagesAreSaved(): void
    {
        $long = str_repeat('ж', 200);

        KunenaCategoryTranslation::save(5, ['ru-RU' => ['name' => $long], 'de-DE' => ['name' => 'Allgemein']], ['ru-RU', 'de-DE']);

        $rows = $this->fetchAll('SELECT language, name FROM #__kunena_categories_translations WHERE category_id = 5 ORDER BY language');
        $this->assertSame(['de-DE', 'ru-RU'], array_column($rows, 'language'), 'Both languages are saved.');
        $this->assertSame(mb_strcut($long, 0, 255, 'UTF-8'), $rows[1]['name'], 'Cut at 255 bytes, at a letter.');
    }
}
