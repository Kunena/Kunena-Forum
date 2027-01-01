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
use ReflectionProperty;

/**
 * The upgrade brings the saved numbers of the settings into the range of their fields: the save checks every field with its range
 * (the ranges came in 8.0), so a value saved before (an edit time of an hour: 3600 > 999 then, an image size of 80000) blocked
 * every save of the settings, on the page of Kunena and on the options page of Joomla. A value above the maximum is the maximum, one
 * below the minimum the minimum, a text in a number field is removed (the default of the field); the other settings stay.
 */
final class SettingsInRangeTest extends IntegrationTestCase implements DBTestInterface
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

        require_once Files::path('src/admin/install/sql/updates/php/8.0.0-2026-11-29_settings_in_range.php');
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
     * The settings of Kunena after the step, for a forum with these settings.
     *
     * @return  array<string, mixed>
     */
    private function afterStep(string $params): array
    {
        // Not with insertRows(): the tests would empty the table before the next test, after tearDown() dropped it.
        $db = $this->getDBDriver();
        $db->setQuery(
            'REPLACE INTO #__extensions (extension_id, type, element, params) VALUES (10, ' . $db->quote('component') . ', '
            . $db->quote('com_kunena') . ', ' . $db->quote($params) . ')',
        )->execute();

        $result = kunena_800_2026_11_29_settings_in_range(null);
        $this->assertTrue($result['success']);

        return json_decode($this->fetchAll('SELECT params FROM #__extensions WHERE extension_id = 10')[0]['params'], true);
    }

    public function testTheNumbersOutOfTheirRangeAreBroughtIntoIt(): void
    {
        // The grace time has 0 to 86400, the messages per page 1 to 999 (config.xml).
        $this->assertSame(
            ['userEditTimeGrace' => '86400', 'messagesPerPage' => '1', 'boardTitle' => 'Forum', 'threadsPerPage' => '20', 'badges' => ['badges0' => ['group' => '2']]],
            $this->afterStep('{"userEditTimeGrace":"999999","messagesPerPage":"0","thankYouMax":"abc","boardTitle":"Forum","threadsPerPage":"20","badges":{"badges0":{"group":"2"}}}'),
        );
    }

    public function testTheUpgradeRunsTheStep(): void
    {
        $this->assertStringContainsString('<phpfile name="8.0.0-2026-11-29_settings_in_range"/>', Files::read('src/admin/install/kunena.install.upgrade.xml'));
        $this->assertMatchesRegularExpression('/^COM_KUNENA_INSTALL_800_SETTINGS_IN_RANGE\s*=/m', Files::read('src/admin/language/en-GB/com_kunena.install.ini'));
    }

    public function testSettingsInTheirRangeAreLeftAlone(): void
    {
        $this->assertSame(['userEditTimeGrace' => '600'], $this->afterStep('{"userEditTimeGrace":"600"}'));
    }

    /**
     * No maximum is 0 in these settings: 1 cut every signature to one letter, for good at the next save of a profile, and polls to one option.
     */
    public function testNoMaximumStaysNoMaximum(): void
    {
        $settings = ['maxSig' => '0', 'pollNbOptions' => '0', 'pollNbVotesByUser' => '0', 'showSessionStartTime' => '0'];

        $this->assertSame($settings, $this->afterStep(json_encode($settings)));
    }

    /**
     * The numbers #1, #2, #3 of the posts: the settings had no choice with the name of 6.4, and the first save of any setting changed the numbers.
     */
    public function testTheNumbersOfThePostsOf64AreKept(): void
    {
        $this->assertSame(['orderingSystem' => 'lastpost'], $this->afterStep('{"orderingSystem":"replyid"}'));
        $this->assertSame(['orderingSystem' => 'mesid'], $this->afterStep('{"orderingSystem":"mesid"}'));
        $this->assertStringContainsString('value="lastpost"', Files::read('src/admin/config.xml'));
    }
}
