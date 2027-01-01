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

namespace Kunena\Tests\Integration\Component\Administrator\Install;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The new users of an upgraded forum show their birthdate as before (1): the option "Display Age Or Birthdate (New Users)" came with
 * Kunena 8.0 Beta 2, with the birthday (2) as its default. The step stores 1 once on a forum which had a version without the option;
 * a new forum and the choice of a forum which had the option are left as they are.
 */
final class KeepBirthdateDisplayOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        // The configuration which the step reads again: a stand-in, there is no cache here.
        $config = new ReflectionProperty(KunenaConfig::class, 'instance');

        $this->saved = ['container' => Factory::$container, 'language' => Factory::$language, 'config' => $config->getValue()];

        Factory::$container = $container;
        Factory::$language  = $language;
        $config->setValue(null, $this->createStub(KunenaConfig::class));

        // The table of the extensions of Joomla is not in the schema of the tests: it is there for this test only.
        $driver->setQuery("CREATE TABLE IF NOT EXISTS #__extensions (extension_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, type varchar(20) NOT NULL DEFAULT '', element varchar(100) NOT NULL DEFAULT '', params text NOT NULL)")->execute();

        require_once Files::path('src/admin/install/sql/updates/php/8.0.0-2026-12-20_keep_birthdate_display_of_upgraded_forum.php');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();

            Factory::$container = $this->saved['container'];
            Factory::$language  = $this->saved['language'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }

        parent::tearDown();
    }

    /**
     * The settings of Kunena after the step.
     *
     * @return  array<string, mixed>
     */
    private function runStep(): array
    {
        $result = kunena_800_2026_12_20_keep_birthdate_display_of_upgraded_forum(null);
        $this->assertTrue($result['success']);

        $rows = $this->fetchAll('SELECT extension_id, params FROM #__extensions ORDER BY extension_id');
        $this->assertSame('{}', $rows[1]['params'], 'Another extension is not changed.');

        return json_decode($rows[0]['params'], true);
    }

    /**
     * The versions in the history of the forum, the option before and after the step (null: not in the settings).
     *
     * @return  array<string,array{string[],?string,?string}>
     */
    public static function forums(): array
    {
        return [
            'Kunena 7'                                     => [['7.0.6'], null, '1'],
            'a default stored by a step of the same update' => [['6.4.19', '7.0.6'], '2', '1'],
            'Beta 1, which had no option'                  => [['8.0.0-BETA1'], null, '1'],
            'Kunena 7, then a Beta 2 without the option'   => [['7.0.6', '8.0.0-BETA2-DEV'], null, '1'],
            'the choice of an upgraded forum'              => [['7.0.6', '8.0.0-BETA2'], '3', '3'],
            'a new forum of Beta 2'                        => [['8.0.0-BETA2'], null, null],
            'a git checkout'                               => [['@kunenaversion@'], null, null],
            'a new installation'                           => [[], null, null],
        ];
    }

    #[DataProvider('forums')]
    public function testTheOptionAfterTheUpdate(array $versions, ?string $before, ?string $after): void
    {
        $settings = static fn (?string $option): array => ['showStats' => '1', 'template' => 'agora']
            + ($option === null ? [] : ['defaultDisplayAgeBirthdate' => $option]);

        // Not with insertRows(): the tests would empty the table before the next test, after tearDown() dropped it.
        $db = $this->getDBDriver();
        $db->setQuery(
            'INSERT INTO #__extensions (extension_id, type, element, params) VALUES (10, ' . $db->quote('component') . ', '
            . $db->quote('com_kunena') . ', ' . $db->quote(json_encode($settings($before))) . '), (11, ' . $db->quote('module') . ', '
            . $db->quote('com_kunena') . ", '{}')",
        )->execute();

        foreach ($versions as $version) {
            $this->insertRow('#__kunena_version', ['version' => $version, 'versiondate' => '2026-01-01', 'installdate' => '2026-01-01', 'versionname' => 'Test', 'state' => '']);
        }

        $this->insertRow('#__kunena_users', ['userid' => 42, 'displayAgeBirthdate' => 2]);

        $this->assertSame($settings($after), $this->runStep());
        $this->assertSame($settings($after), $this->runStep(), 'A second run changes nothing.');
        $this->assertSame(2, (int) $this->fetchAll('SELECT displayAgeBirthdate FROM #__kunena_users WHERE userid = 42')[0]['displayAgeBirthdate']);
    }
}
