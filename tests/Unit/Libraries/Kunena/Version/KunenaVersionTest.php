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

namespace Kunena\Tests\Unit\Libraries\Kunena\Version;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Version\KunenaVersion;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use stdClass;

/**
 * The version in the database and the line under the pages of the backend.
 */
final class KunenaVersionTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    public function testTheCopyrightEndsWithThisYear(): void
    {
        $this->assertStringContainsString('2008 - ' . date('Y') . ' ', KunenaVersion::getCopyrightHTML());
        $this->assertStringContainsString("2008 - <?php echo date('Y'); ?> ", Files::read('src/site/template/aurelia/layouts/credits/default.php'));
    }

    public function testAnInstallationWhichDidNotFinishIsNoVersion(): void
    {
        $check = static function (array $row): bool {
            $version = new class ((object) $row) extends KunenaVersion {
                public function __construct(private readonly stdClass $row)
                {
                }

                public function getDBVersion($prefix = 'kunena_'): stdClass
                {
                    return $this->row;
                }
            };

            return $version->checkVersion();
        };

        $this->assertTrue($check(['version' => '8.0.0', 'state' => '']));
        $this->assertFalse($check(['version' => '8.0.0', 'state' => '{"step":3}']));
        $this->assertFalse($check(['state' => '']), 'no row');
    }

    public function testWithoutTheTableThereIsNoVersion(): void
    {
        $saved = EmptyDatabase::install();

        try {
            $this->assertEquals((object) ['state' => ''], (new KunenaVersion())->getDBVersion());
        } finally {
            Factory::$container = $saved;
        }
    }
}
