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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Forum\Libraries\Tools\KunenaSettingsHistory;
use Kunena\Forum\Libraries\Tools\KunenaSettingsSnapshot;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;

/**
 * The settings of a file of "Export and import" get the checks of the settings snapshot: a value which does not fit the number field
 * of its setting was saved ("thankYouMax": "abc", and every page of a topic was an error), and the import was not in the history of
 * the settings, which records each change of them.
 */
final class KunenaCategoryTransferConfigTest extends LibraryTestCase
{
    protected array $settings = ['boardTitle' => 'Old', 'thankYouMax' => '10', 'messagesPerPage' => '6'];

    private bool $created = false;

    protected function setUp(): void
    {
        parent::setUp();

        $driver = $this->getDBDriver();
        Factory::$container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));

        $me          = new User();
        $me->id      = 5;
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getIdentity')->willReturn($me);
        Factory::$application = $application;

        $record         = new ComponentRecord(['option' => 'com_kunena', 'enabled' => 1]);
        $record->params = new Registry($this->settings);
        $this->replace(ComponentHelper::class, 'components', ['com_kunena' => $record]);

        // The table of the extensions of Joomla is not in the schema of the tests: it is there for this test only.
        $driver->setQuery("CREATE TABLE IF NOT EXISTS #__extensions (extension_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, name varchar(100) NOT NULL DEFAULT '', type varchar(20) NOT NULL DEFAULT '', element varchar(100) NOT NULL DEFAULT '', params text NOT NULL)")->execute();
        $this->created = true;
        $driver->setQuery(
            "INSERT INTO #__extensions (name, type, element, params) VALUES ('com_kunena', 'component', 'com_kunena', "
            . $driver->quote((string) json_encode($this->settings)) . ')',
        )->execute();
        DBTestHelper::markDirty('#__kunena_logs');
    }

    protected function tearDown(): void
    {
        if ($this->created) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        }

        parent::tearDown();
    }

    private function import(array $config): array
    {
        $result = KunenaCategoryTransfer::importOnSite(['categories' => [], 'config' => $config], 0, true, true);

        return [$result['config'], json_decode($this->fetchAll('SELECT params FROM #__extensions')[0]['params'], true)];
    }

    public function testAValueWhichDoesNotFitItsNumberFieldIsNotImported(): void
    {
        [$count, $params] = $this->import(['boardTitle' => 'New', 'thankYouMax' => 'abc', 'messagesPerPage' => 0]);

        $this->assertSame(['boardTitle' => 'New', 'thankYouMax' => '10', 'messagesPerPage' => '6'], $params);
        $this->assertSame(1, $count);
    }

    public function testTheImportIsInTheHistoryOfTheSettings(): void
    {
        $this->import(['boardTitle' => 'New']);

        $rows = $this->fetchAll('SELECT user_id, data FROM #__kunena_logs');

        $this->assertCount(1, $rows);
        $this->assertSame(5, (int) $rows[0]['user_id']);
        $data = json_decode($rows[0]['data'], true);
        $this->assertSame('import', $data['source']);
        $this->assertSame(['boardTitle'], array_keys($data['changes']));
    }

    /**
     * A new forum stores no settings, and its first save stores all: only the one which is not the default is a change.
     */
    public function testTheFirstSaveOfASettingIsTheOnlyChange(): void
    {
        $defaults = KunenaSettingsSnapshot::defaultsOnSite();
        $this->assertGreaterThan(50, \count($defaults));
        $params = $this->getDBDriver()->quote((string) json_encode(['boardTitle' => 'New'] + $defaults));
        $this->getDBDriver()->setQuery("UPDATE #__extensions SET params = $params")->execute();

        $this->assertSame(1, KunenaSettingsHistory::recordOnSite([]));
        $data = json_decode($this->fetchAll('SELECT data FROM #__kunena_logs')[0]['data'], true);
        $this->assertSame(['boardTitle' => [$defaults['boardTitle'], 'New']], $data['changes']);
    }
}
