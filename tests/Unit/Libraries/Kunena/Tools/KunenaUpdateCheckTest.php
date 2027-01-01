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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaUpdateCheck as U;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Before you update" compares the versions with the minimums of the package script, and finds the newest update
 * file of the database.
 */
final class KunenaUpdateCheckTest extends UnitTestCase
{
    public function testTheVersions(): void
    {
        $this->assertSame(U::OK, U::versionStatus('8.4.3', '8.4.1'));
        $this->assertSame(U::OK, U::versionStatus('8.4.1-1+ubuntu24.04', '8.4.1'));
        $this->assertSame(U::PROBLEM, U::versionStatus('8.3.9', '8.4.1'));
        $this->assertSame(U::OK, U::versionStatus('10.11.6-MariaDB-log', '10.6'));
        $this->assertSame('10.11.6', U::clean('10.11.6-MariaDB'));
    }

    public function testTheNewestUpdateFile(): void
    {
        $this->assertSame('8.0.0-DEV', U::latestSchema(['/x/6.0.0-BETA1-DEV.sql', '/x/7.1.0-BETA3-DEV.sql', '/x/8.0.0-DEV.sql', '/x/README.md', '/x/7.10.0.sql']));
        $this->assertSame('', U::latestSchema([]));
    }

    /**
     * The plugins of the package, whoever wrote them, are no plugins of other developers.
     */
    public function testThePluginsOfThePackage(): void
    {
        $shipped = U::shippedPlugins(Files::read('src/pkg_kunena.xml'));

        $this->assertArrayHasKey('kunena/gravatar', $shipped);
        $this->assertArrayHasKey('finder/kunena', $shipped);
        $this->assertArrayNotHasKey('kunena/someoneelse', $shipped);
        // An add-on since 8.0: it gets its own updates.
        $this->assertArrayNotHasKey('kunena/easysocial', $shipped);
        $this->assertNull(U::shippedPlugins(''));
    }

    /**
     * The minimums are those of the package script, which refuses to install below them.
     */
    public function testTheMinimumsAreThoseOfThePackage(): void
    {
        $script = Files::read('src/script.php');

        $this->assertStringContainsString("\$minimumJoomla = '" . U::MIN_JOOMLA . "'", $script);
        $this->assertMatchesRegularExpression("/'8\\.4'\\s*=>\\s*'" . preg_quote(U::MIN_PHP, '/') . "'/", $script);
        $this->assertMatchesRegularExpression("/'8\\.0'\\s*=>\\s*'" . preg_quote(U::MIN_MYSQL, '/') . "'/", $script);
        $this->assertMatchesRegularExpression("/'" . preg_quote(U::MIN_MARIADB, '/') . "'\\s*=>\\s*'" . preg_quote(U::MIN_MARIADB, '/') . "',\\s*'0'/", $script);
        $this->assertStringContainsString("\$extensions = ['" . implode("', '", U::EXTENSIONS) . "']", $script);
    }

    /**
     * The version of a template of another developer is in its manifest.
     */
    public function testTheVersionOfAnOwnTemplate(): void
    {
        $this->requireJoomla();
        $folder = JPATH_SITE . '/components/com_kunena/template/updatechecktest' . bin2hex(random_bytes(3));

        try {
            mkdir($folder . '/config', 0755, true);
            file_put_contents($folder . '/config/template.xml', '<extension><version>1.2.0</version></extension>');

            $this->assertContains(basename($folder) . ' 1.2.0', $this->invoke(U::class, 'templatesCheck')[3]);
        } finally {
            @unlink($folder . '/config/template.xml');
            @rmdir($folder . '/config');
            @rmdir($folder);
        }
    }

    /**
     * The package refuses the first releases of some branches (MySQL 8.4.0, MariaDB 11.4.1): the tool told that they are fine.
     */
    public function testTheMinimumOfEachBranchIsTheOneOfThePackage(): void
    {
        $script = Files::read('src/script.php');

        foreach (['MySQL' => false, 'mariaDB' => true] as $name => $mariadb) {
            preg_match("/'" . $name . "' => \\[(.*?)\\]/s", $script, $list);
            preg_match_all("/'(\\d+\\.\\d+)'\\s*=> '([\\d.]+)'/", $list[1] ?? '', $rows, PREG_SET_ORDER);
            $this->assertNotSame([], $rows);

            foreach ($rows as [, $branch, $oldest]) {
                [$major, $minor, $patch] = array_map(intval(...), explode('.', $oldest . '.0'));
                $check                   = static fn (string $version): string => U::versionStatus($version, \defined(U::class . '::MYSQL_BRANCHES') ? U::databaseMinimum($version, $mariadb) : ($mariadb ? U::MIN_MARIADB : U::MIN_MYSQL));

                $this->assertSame(U::OK, $check("$major.$minor.$patch"), "$name $branch");

                if ($patch > 0) {
                    $this->assertSame(U::PROBLEM, $check("$major.$minor." . ($patch - 1)), "$name $branch");
                }
            }
        }
    }
}
