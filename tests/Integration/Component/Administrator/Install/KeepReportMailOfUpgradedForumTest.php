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
 * The moderators of an upgraded forum get the reports by e-mail as before: the option came with Kunena 8.0, off by default, and a report of a forum
 * without a plugin for the reports was refused. A new forum and the choice of a forum which had the option are left as they are.
 */
final class KeepReportMailOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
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

        require_once Files::path('src/admin/install/sql/updates/php/8.0.0-2026-12-27_keep_report_mail_of_upgraded_forum.php');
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
        $result = kunena_800_2026_12_27_keep_report_mail_of_upgraded_forum(null);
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
            'Kunena 7'                                      => [['7.1.3'], null, '1'],
            'a default stored by a step of the same update' => [['6.4.19', '7.1.3'], '0', '1'],
            'the choice of an upgraded forum'               => [['7.1.3', '8.0.0-RC1'], '0', '0'],
            'a new forum of 8.0'                            => [['8.0.0-RC1'], null, null],
            'a git checkout'                                => [['@kunenaversion@'], null, null],
            'a new installation'                            => [[], null, null],
        ];
    }

    #[DataProvider('forums')]
    public function testTheOptionAfterTheUpdate(array $versions, ?string $before, ?string $after): void
    {
        $settings = static fn (?string $option): array => ['showStats' => '1', 'template' => 'agora']
            + ($option === null ? [] : ['reportMail' => $option]);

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

        $this->assertSame($settings($after), $this->runStep());
        $this->assertSame($settings($after), $this->runStep(), 'A second run changes nothing.');
    }

    public function testTheUpdateRunsTheStep(): void
    {
        $this->assertStringContainsString('<phpfile name="8.0.0-2026-12-27_keep_report_mail_of_upgraded_forum"/>', Files::read('src/admin/install/kunena.install.upgrade.xml'));
    }
}
