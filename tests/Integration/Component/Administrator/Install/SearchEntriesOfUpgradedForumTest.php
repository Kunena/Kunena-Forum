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

namespace Kunena\Tests\Integration\Component\Administrator\Install;

use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The entries of the posts in Smart Search which Kunena 6.4 and 7.1 made get the key of Kunena 8.0: they were found no more, so a post
 * was there twice after an edit, and the text of a deleted post stayed in the search.
 */
class SearchEntriesOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const KEY = 'index.php?option=com_kunena&view=topic&id=';

    protected function setUp(): void
    {
        parent::setUp();

        // The tables of Smart Search are not in the schema of the tests: they are there for this test only.
        $this->getDBDriver()->setQuery('CREATE TABLE #__finder_links (link_id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, url varchar(255) NOT NULL, published tinyint NOT NULL DEFAULT 1, type_id int NOT NULL, KEY idx_url (url(75)))')->execute();
        $this->getDBDriver()->setQuery('CREATE TABLE #__finder_types (id int unsigned NOT NULL PRIMARY KEY, title varchar(100) NOT NULL)')->execute();
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__finder_links')->execute();
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__finder_types')->execute();

        parent::tearDown();
    }

    /**
     * In the mode of Joomla: the older entries ("old2") are no number, and the last step ended with an error there, which the upgrade does not
     * tell. The deleted posts stayed in the search.
     */
    private function upgrade(): void
    {
        $this->getDBDriver()->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'")->execute();

        try {
            foreach (simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//query') as $query) {
                if (str_contains((string) $query, '#__finder_links')) {
                    $this->getDBDriver()->setQuery((string) $query)->execute();
                }
            }
        } finally {
            $this->getDBDriver()->setQuery("SET SESSION sql_mode = ''")->execute();
        }
    }

    public function testTheEntriesGetTheKeyOf8(): void
    {
        // Not with insertRow(): the tests would empty these tables before the next test, after tearDown() dropped them.
        $db = $this->getDBDriver();
        $db->setQuery("INSERT INTO #__finder_types (id, title) VALUES (1, 'Article'), (2, 'Forum Post')")->execute();

        foreach ([10 => 0, 11 => 0, 12 => 2, 13 => 0] as $id => $hold) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => 5, 'catid' => 2, 'subject' => 'Post', 'time' => 1000, 'hold' => $hold]);
        }

        $links = [
            1 => ['/forum/main/5-topic#10', 2],
            // The same post, on another page since.
            2 => ['/forum/main/5-topic#11', 2],
            3 => ['/forum/main/5-topic?start=20#11', 2],
            // In the trash; deleted for good.
            4 => ['/index.php?option=com_kunena&view=topic&catid=2&id=5&Itemid=9#12', 2],
            5 => ['/forum/main/5-topic#99', 2],
            // An early 8.0 made the entry again.
            6 => ['/forum/main/5-topic#13', 2],
            7 => [self::KEY . '13', 2],
            8 => ['/forum/main/5-topic', 2],
            9 => ['index.php?option=com_content&view=article&id=10', 1],
        ];

        foreach ($links as $id => [$url, $type]) {
            $db->setQuery("INSERT INTO #__finder_links (link_id, url, type_id) VALUES ($id, " . $db->quote($url) . ", $type)")->execute();
        }

        $expected = [
            [self::KEY . '10', 1], [self::KEY . 'old2', 0], [self::KEY . '11', 1], [self::KEY . '12', 0], [self::KEY . '99', 0],
            [self::KEY . 'old6', 0], [self::KEY . '13', 1], [self::KEY . 'old8', 0], ['index.php?option=com_content&view=article&id=10', 1],
        ];

        // The update of a pre-release runs the steps of 8.0 again.
        for ($run = 1; $run <= 2; $run++) {
            $this->upgrade();
            $rows = $this->fetchAll('SELECT url, published FROM #__finder_links ORDER BY link_id');
            $this->assertSame($expected, array_map(static fn (array $row): array => [$row['url'], (int) $row['published']], $rows), "Run $run");
        }
    }
}
