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

namespace Kunena\Tests\Unit\Language;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The language package installs every language with all its files. The build puts each .ini file of a language in the package, but
 * Joomla installs only the files which the manifest names, without an error for the others: the texts of the template Agora were in
 * the package and never on a site.
 */
final class LanguagePackageTest extends UnitTestCase
{
    private const string MANIFESTS = 'src/admin/language/all/manifests/com_kunena_';

    #[DataProvider('languages')]
    public function testTheManifestNamesEveryFileOfTheLanguage(string $language): void
    {
        $path = Files::path(self::MANIFESTS . $language . '.xml');

        $this->assertFileExists($path);

        $named = [];

        foreach (simplexml_load_file($path)->fileset->files as $files) {
            $names = array_map(strval(...), iterator_to_array($files->filename, false));
            sort($names);

            $named[$files['folder'] . ' to ' . $files['target']] = $names;
        }

        $this->assertSame(
            [
                "admin to administrator/language/$language" => $this->files("src/admin/language/$language"),
                "site to language/$language"                => $this->files("src/site/language/$language"),
            ],
            $named,
        );
    }

    public static function languages(): array
    {
        $languages = array_map(basename(...), glob(Files::path('src/admin/language') . '/*-*', GLOB_ONLYDIR));

        return array_combine($languages, array_map(static fn (string $language): array => [$language], $languages));
    }

    public function testTheBuildMakesAPackageOfEveryLanguage(): void
    {
        $this->assertSame(1, preg_match('/name="languages"\s+value="([^"]+)"/', file_get_contents(Files::path('build.xml')), $match));

        $built     = preg_split('/[\s,]+/', trim($match[1]));
        $languages = array_keys(self::languages());
        sort($built);
        sort($languages);

        $this->assertSame($languages, $built);
    }

    /**
     * @return  string[]  The language files of the component in a folder. Those of the menu module (mod_*) are installed by the module.
     */
    private function files(string $folder): array
    {
        $files = array_map(basename(...), glob(Files::path($folder) . '/*.ini'));
        $files = array_values(array_filter($files, static fn (string $file): bool => !str_starts_with($file, 'mod_')));
        sort($files);

        return $files;
    }
}
