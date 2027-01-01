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

namespace Kunena\Tests\Unit\Libraries\Kunena\Installer;

use Kunena\Forum\Libraries\Installer\KunenaExtensionCatalog;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

/**
 * The list of Kunena > Plugins > Install: the extensions of kunena.org which fit this Kunena, and what can be installed.
 */
final class KunenaExtensionCatalogTest extends UnitTestCase
{
    private const string FEED = 'https://www.kunena.org/index.php?option=com_kunenaextensions&view=releases&format=json';

    /**
     * A release of the list of kunena.org, as its JSON view writes it.
     */
    private static function release(int $id, string $type, string $element, string $version, string $kunena, array $more = []): array
    {
        return array_replace_recursive([
            'id'        => $id * 10,
            'extension' => ['id' => $id, 'title' => 'Extension ' . $id, 'type' => $type, 'element' => $element, 'folder' => '', 'summary' => 'What it does.', 'official' => true, 'paid' => false],
            'version'   => $version,
            'stability' => 'stable',
            'security'  => false,
            'date'      => '2026-11-01T10:00:00+00:00',
            'kunena'    => $kunena,
            'url'       => 'https://www.kunena.org/download/extension-' . $id,
            'download'  => 'https://www.kunena.org/index.php?option=com_kunenaextensions&task=download.file&id=' . ($id * 10),
        ], $more);
    }

    private static function parse(array $releases, string $series = '8.0'): array
    {
        return KunenaExtensionCatalog::parse(json_encode(['releases' => $releases]), $series, self::FEED);
    }

    public static function fitsProvider(): array
    {
        return [
            'one of the series'                                   => ['7.1, 8.0', '1.0.0', true],
            'the major with x'                                    => ['8.x', '1.0.0', true],
            'a patch version'                                     => ['8.0.2', '1.0.0', true],
            'separated by slashes'                                => ['7.1 / 8.0', '1.0.0', true],
            'an older series'                                     => ['6.x', '6.2.2', false],
            'another minor'                                       => ['8.1', '1.0.0', false],
            'a major which begins the same'                       => ['80', '1.0.0', false],
            'no Kunena versions, its own version of the series'   => ['', '8.0.0-BETA1', true],
            'no Kunena versions, another series'                  => ['', '7.1.2', false],
            'no Kunena versions, a version which begins the same' => ['', '8.01', false],
        ];
    }

    #[DataProvider('fitsProvider')]
    public function testAReleaseFitsTheSeriesOfThisKunena(string $kunena, string $version, bool $fits): void
    {
        $this->assertSame($fits, KunenaExtensionCatalog::fits($kunena, $version, '8.0'));
    }

    public function testAFullVersionOfKunenaIsCutToItsSeries(): void
    {
        $this->assertTrue(KunenaExtensionCatalog::fits('8.0', '1.0.0', '8.0.0-DEV'));
    }

    public function testTheListKeepsTheExtensionsOfThisSeriesWithoutKunenaItself(): void
    {
        $entries = self::parse([
            self::release(1, 'package', 'pkg_kunena', '8.0.0-BETA1', ''),
            self::release(2, 'plugin', 'webhooks', '1.0.0', '7.1, 8.0', ['extension' => ['folder' => 'kunena']]),
            self::release(3, 'module', 'mod_kunenalatest', '6.2.2', '6.x'),
            self::release(4, 'language', 'pkg_kunena_languages', '8.0.0-BETA1', ''),
        ]);

        $this->assertSame(['webhooks', 'pkg_kunena_languages'], array_column($entries, 'element'));
        $this->assertSame('kunena', $entries[0]['folder']);
        $this->assertSame('https://www.kunena.org/index.php?option=com_kunenaextensions&task=download.file&id=20', $entries[0]['download']);
    }

    public function testAnExtensionOfAnotherAuthorIsLeftOut(): void
    {
        $this->assertSame([], self::parse([self::release(5, 'plugin', 'other', '1.0.0', '8.0', ['extension' => ['official' => false]])]));
    }

    public function testTheNewestReleaseOfAnExtensionIsKept(): void
    {
        $entries = self::parse([
            self::release(6, 'module', 'mod_kunenapoll', '1.0.0', '8.0'),
            self::release(6, 'module', 'mod_kunenapoll', '1.2.0', '8.0'),
            self::release(6, 'module', 'mod_kunenapoll', '1.1.0', '8.0'),
        ]);

        $this->assertCount(1, $entries);
        $this->assertSame('1.2.0', $entries[0]['version']);
    }

    public function testAPaidExtensionHasNoFileButItsPage(): void
    {
        $entries = self::parse([
            self::release(7, 'plugin', 'poweredby', '1.5.1', '8.0', ['extension' => ['paid' => true]]),
            self::release(8, 'template', 'blueeagle', '1.6.8', '8.0', ['extension' => ['paid' => true]]),
        ]);

        $this->assertSame(['', ''], array_column($entries, 'download'));
        $this->assertSame(['https://www.kunena.org/download/extension-7', 'https://www.kunena.org/download/extension-8'], array_column($entries, 'page'));
        $this->assertSame([true, true], array_column($entries, 'paid'));
    }

    public function testAFreeTemplateKeepsItsFileForTheTemplateManager(): void
    {
        $entries = self::parse([self::release(15, 'template', 'nova', '1.0.0', '8.0')]);

        $this->assertSame('template', $entries[0]['type']);
        $this->assertSame('https://www.kunena.org/index.php?option=com_kunenaextensions&task=download.file&id=150', $entries[0]['download']);
        $this->assertNotContains('template', KunenaExtensionCatalog::INSTALLABLE);
    }

    public function testTheTemplateManagerTakesAFileOfTheHostOfTheList(): void
    {
        $this->assertTrue(KunenaExtensionCatalog::allowsDownload('https://www.kunena.org/index.php?option=com_kunenaextensions&task=download.file&id=150', self::FEED));
        $this->assertTrue(KunenaExtensionCatalog::allowsDownload('https://WWW.Kunena.org/x.zip'));
    }

    #[DataProvider('foreignAddressProvider')]
    public function testTheTemplateManagerRefusesAFileOfAnotherAddress(string $download): void
    {
        $this->assertFalse(KunenaExtensionCatalog::allowsDownload($download, self::FEED));
    }

    public function testTheTemplateManagerRefusesAnEmptyAddress(): void
    {
        $this->assertFalse(KunenaExtensionCatalog::allowsDownload('', self::FEED));
    }

    public static function foreignAddressProvider(): array
    {
        return [
            'another host'               => ['https://example.com/plugin.zip'],
            'a host which ends the same' => ['https://evil-www.kunena.org.example.com/plugin.zip'],
            'no https'                   => ['http://www.kunena.org/plugin.zip'],
            'a user in the address'      => ['https://www.kunena.org@example.com/plugin.zip'],
            'not an address'             => ['javascript:alert(1)'],
        ];
    }

    #[DataProvider('foreignAddressProvider')]
    public function testAFileIsTakenOnlyFromTheHostOfTheListOverHttps(string $download): void
    {
        $entries = self::parse([self::release(9, 'plugin', 'kunenaembed', '1.0.0', '8.0', ['download' => $download, 'url' => $download])]);

        $this->assertSame('', $entries[0]['download']);
        $this->assertSame('', $entries[0]['page']);
    }

    public function testThePictureOfAnExtensionIsTakenOnlyFromTheHostOfTheList(): void
    {
        $picture = 'https://www.kunena.org/images/extensions/kunena-topic-embed/thumbnail.webp';
        $entries = self::parse([
            self::release(1, 'plugin', 'one', '1.0.0', '8.0', ['extension' => ['thumbnail' => $picture]]),
            self::release(2, 'plugin', 'two', '1.0.0', '8.0', ['extension' => ['thumbnail' => 'https://evil.example/thumbnail.webp']]),
            self::release(3, 'plugin', 'three', '1.0.0', '8.0', ['extension' => ['thumbnail' => 'http://www.kunena.org/images/a.webp']]),
            self::release(4, 'plugin', 'four', '1.0.0', '8.0'),
        ]);

        $this->assertSame([$picture, '', '', ''], array_column($entries, 'thumbnail'));
    }

    public function testTheListIsOrderedByTypeThenByTitle(): void
    {
        $entries = self::parse([
            self::release(10, 'module', 'mod_b', '1.0.0', '8.0', ['extension' => ['title' => 'B module']]),
            self::release(11, 'plugin', 'z', '1.0.0', '8.0', ['extension' => ['title' => 'Z plugin']]),
            self::release(12, 'module', 'mod_a', '1.0.0', '8.0', ['extension' => ['title' => 'a module']]),
            self::release(13, 'plugin', 'a', '1.0.0', '8.0', ['extension' => ['title' => 'A plugin']]),
        ]);

        $this->assertSame(['A plugin', 'Z plugin', 'a module', 'B module'], array_column($entries, 'title'));
    }

    public static function unreadableProvider(): array
    {
        return [
            'not JSON'         => ['<html>Forbidden</html>'],
            'no releases'      => ['{"error":"x"}'],
            'releases no list' => ['{"releases":"x"}'],
        ];
    }

    #[DataProvider('unreadableProvider')]
    public function testAnAnswerWhichIsNotTheListIsAnError(string $json): void
    {
        $this->expectException(UnexpectedValueException::class);

        KunenaExtensionCatalog::parse($json, '8.0', self::FEED);
    }

    public function testBrokenRowsAreSkipped(): void
    {
        $entries = KunenaExtensionCatalog::parse(
            json_encode(['releases' => ['x', ['version' => '1.0.0'], self::release(14, 'plugin', 'ok', '1.0.0', '8.0')]]),
            '8.0',
            self::FEED,
        );

        $this->assertSame(['ok'], array_column($entries, 'element'));
    }

    public static function statusProvider(): array
    {
        return [
            'not installed'         => [null, '1.0.0', 'install'],
            'an older version'      => ['1.0.0', '1.1.0', 'update'],
            'the same version'      => ['1.0.0', '1.0.0', 'installed'],
            'a newer version'       => ['1.2.0', '1.1.0', 'installed'],
            'two parts and three'   => ['1.0', '1.0.0', 'installed'],
            'a development version' => ['8.0.0-DEV', '8.0.0-BETA1', 'update'],
            'the case of the stage' => ['8.0.0-beta1', '8.0.0-BETA1', 'installed'],
        ];
    }

    #[DataProvider('statusProvider')]
    public function testTheStatusComparesTheInstalledVersionWithTheList(?string $installed, string $latest, string $status): void
    {
        $this->assertSame($status, KunenaExtensionCatalog::status($installed, $latest));
    }

    public function testThePluginsOfOneElementInTwoGroupsHaveTwoKeys(): void
    {
        $this->assertNotSame(KunenaExtensionCatalog::key('plugin', 'kunena', 'search'), KunenaExtensionCatalog::key('plugin', 'kunena', 'actionlog'));
        $this->assertSame(KunenaExtensionCatalog::key('language', 'pkg_kunena_languages'), KunenaExtensionCatalog::key('package', 'pkg_kunena_languages'));
    }
}
