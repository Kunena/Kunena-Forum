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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The import of categories: they come after the ones of the forum, in the order which they had on the other forum.
 */
final class KunenaCategoryTransferOrderTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return ToolsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The content languages of Joomla, which the schema of the tests does not have: none.
        $this->getDBDriver()->setQuery('CREATE TABLE IF NOT EXISTS #__languages (lang_id int, lang_code varchar(7), title varchar(50), published int, ordering int NOT NULL DEFAULT 0)')->execute();
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__languages')->execute();

        parent::tearDown();
    }

    /**
     * @param   string[]  $names  The sections of a forum.
     */
    private function forum(int $id, array $names): void
    {
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_categories')->execute();
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_aliases')->execute();

        foreach ($names as $i => $name) {
            $this->insertRow('#__kunena_categories', ['id' => $id + $i, 'parentid' => 0, 'name' => $name, 'alias' => strtolower($name), 'ordering' => $i + 1, 'channels' => 'THIS'] + self::category());
        }
    }

    public function testTheImportedCategoriesComeAfterTheOthersInTheirOrder(): void
    {
        $this->forum(100, ['Welcome', 'Zebra', 'Cars', 'Bikes']);
        $file = json_decode((string) json_encode(KunenaCategoryTransfer::export(KunenaCategoryTransfer::rowsOnSite(true), 0)), true);
        $this->forum(20, ['Rules', 'News', 'Help']);

        $this->assertSame(4, KunenaCategoryTransfer::importOnSite($file, 0, false, false)['categories']);
        $this->assertSame(
            ['Rules', 'News', 'Help', 'Welcome', 'Zebra', 'Cars', 'Bikes'],
            array_column($this->fetchAll('SELECT name FROM #__kunena_categories WHERE parentid = 0 ORDER BY ordering, id'), 'name'),
        );
    }
    /**
     * Old categories which share a number: each save numbers them again, so the last place is another one after each import.
     */
    public function testAlsoWhenTheOthersHaveTheSameNumber(): void
    {
        $this->forum(100, ['Welcome', 'Zebra', 'Cars', 'Bikes']);
        $file = json_decode((string) json_encode(KunenaCategoryTransfer::export(KunenaCategoryTransfer::rowsOnSite(true), 0)), true);
        $this->forum(20, ['Help', 'News', 'Rules']);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET ordering = 0')->execute();

        $this->assertSame(4, KunenaCategoryTransfer::importOnSite($file, 0, false, false)['categories']);
        $this->assertSame(
            ['Help', 'News', 'Rules', 'Welcome', 'Zebra', 'Cars', 'Bikes'],
            array_column($this->fetchAll('SELECT name FROM #__kunena_categories WHERE parentid = 0 ORDER BY ordering, id'), 'name'),
        );
    }
}
