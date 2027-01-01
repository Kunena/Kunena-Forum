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

/**
 * The messages of the tasks (post, delete, subscribe...) are translated when the task runs: only the language file which the
 * dispatcher loads for every request (com_kunena.ini of the site), the one of the library, and the files which the controller loads
 * itself are there then. The files of the pages (com_kunena.views.ini, .templates.ini, .models.ini) are loaded for a page only, so a
 * key of them showed as its name: "COM_KUNENA_WARNING_READONLY" was the notice of every task refused in read-only mode.
 */
final class TaskMessagesLanguageTest extends UnitTestCase
{
    public function testTheKeysOfTheTasksAreInAFileWhichIsLoaded(): void
    {
        $keys = [];

        foreach (['src/site/language/en-GB/com_kunena.ini', 'src/admin/language/en-GB/com_kunena.libraries.ini'] as $file) {
            $keys += $this->keys($file);
        }

        $controllers = array_merge(
            glob(Files::path('src/site/src/Controllers') . '/*.php'),
            glob(Files::path('src/site/src/Controllers') . '/*/*.php'),
            [Files::path('src/libraries/kunena/src/Controller/KunenaController.php')],
        );
        $missing = [];

        foreach ($controllers as $controller) {
            $source = str_replace("\r\n", "\n", (string) file_get_contents($controller));
            $loaded = $keys;

            // The files which the controller loads itself (KunenaFactory::loadLanguage('com_kunena.controllers', 'admin')).
            preg_match_all("/loadLanguage\\('([a-z_.]+)'(?:, '(site|admin)')?\\)/", $source, $loads, PREG_SET_ORDER);

            foreach ($loads as $load) {
                $file = 'src/' . (($load[2] ?? '') === 'admin' ? 'admin' : 'site') . '/language/en-GB/' . $load[1] . '.ini';

                if (is_file(Files::path($file))) {
                    $loaded += $this->keys($file);
                }
            }

            preg_match_all("/Text::(?:_|sprintf)\\('(COM_KUNENA_[A-Z0-9_]+)'/", $source, $used);

            foreach (array_unique($used[1]) as $key) {
                if (!isset($loaded[$key])) {
                    $missing[] = basename($controller) . ': ' . $key;
                }
            }
        }

        $this->assertGreaterThan(5, \count($controllers));
        $this->assertSame([], $missing);
    }

    /**
     * The keys of a language file.
     */
    private function keys(string $file): array
    {
        $keys = [];

        foreach (file(Files::path($file)) as $line) {
            if (preg_match('/^([A-Z0-9_]+)\s*=/', $line, $match)) {
                $keys[$match[1]] = true;
            }
        }

        return $keys;
    }
}
