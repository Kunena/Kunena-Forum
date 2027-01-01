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

namespace Kunena\Tests\Unit\Libraries\Kunena\Install;

use Joomla\Database\DatabaseDriver;
use Kunena\Forum\Libraries\Install\KunenaModelInstall;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PDOException;
use RuntimeException;
use SimpleXMLElement;

/**
 * A query of the upgrade file which fails is reported, unless it is marked silenterror: before, it was only reported when the
 * failed query had changed rows, which a failed query never has.
 */
final class KunenaModelInstallTest extends UnitTestCase
{
    private function model(): KunenaModelInstall
    {
        $this->requireJoomla();

        $db = $this->createStub(DatabaseDriver::class);
        $db->method('execute')->willThrowException(new RuntimeException('Unknown column'));
        $db->method('getAffectedRows')->willReturn(0);

        return self::bare(KunenaModelInstall::class, ['db' => $db]);
    }

    public function testAFailingQueryIsReported(): void
    {
        $query  = "ALTER TABLE `#__kunena_messages` ADD `scheduled_time` int(11) NOT NULL default '0'";
        $result = $this->model()->processUpgradeXMLNode(new SimpleXMLElement('<query>' . $query . '</query>'));

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertSame('SQL Query: ' . $query, $result['action']);
    }

    public function testAFailingSilentQueryIsNotReported(): void
    {
        $action = new SimpleXMLElement('<query mode="silenterror">ALTER TABLE `#__kunena_messages` ADD `scheduled_time` int(11)</query>');

        $this->assertNull($this->model()->processUpgradeXMLNode($action));
    }

    /**
     * All queries of the upgrade are silent, since most of them may find their work done. A full disk, a missing right or a lock which was
     * not given was silent too: the administrator read that the database was upgraded.
     */
    public function testAnErrorOfTheServerIsToldInTheSilentModeToo(): void
    {
        $this->requireJoomla();

        $pdo            = new PDOException('SQLSTATE[42000]: ALTER command denied');
        $pdo->errorInfo = ['42000', 1142, 'ALTER command denied'];

        foreach (
            [
                [new RuntimeException('Lock wait timeout exceeded', 1205), 'Lock wait timeout exceeded'],
                [new RuntimeException('ALTER command denied', 0, $pdo), 'ALTER command denied'],
                [new RuntimeException('Duplicate column name', 1060), null],
                [new RuntimeException("Can't DROP 'x'; check that column/key exists", 1091), null],
            ] as [$error, $told]
        ) {
            $db = $this->createStub(DatabaseDriver::class);
            $db->method('execute')->willThrowException($error);

            $result = self::bare(KunenaModelInstall::class, ['db' => $db])
                ->processUpgradeXMLNode(new SimpleXMLElement('<query mode="silenterror">ALTER TABLE x</query>'));

            $this->assertSame($told, $result['action'] ?? null);
        }
    }

    /**
     * A site in German whose only published content language is English: the items of the menu got English titles. (The tool needs a site: its code
     * is read.)
     */
    public function testTheMenuIsInTheLanguageOfTheSite(): void
    {
        $this->assertMatchesRegularExpression("/\\\$langCode = ComponentHelper::getParams\\('com_languages'\\)->get\\('site', 'en-GB'\\);/", Files::read('src/libraries/kunena/src/Install/KunenaModelInstall.php'));
    }
}
