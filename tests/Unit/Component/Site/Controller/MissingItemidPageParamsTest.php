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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A page without an Itemid is not redirected when the visitor sees no menu item of the forum: its parameters ($params) must still
 * be those of the page then. The Misc page and the topics of the moderators put the address of the redirect in $params and read
 * the parameters after it ("Call to a member function get() on array", an error 500 for a guest of a forum of registered users).
 * The menu item which is looked for may be missing too: its id is read without a warning. (The pages need a whole site: their code
 * is read.)
 */
final class MissingItemidPageParamsTest extends UnitTestCase
{
    public function testTheParametersOfThePageAreNotTheRedirect(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/src/Controller'), FilesystemIterator::SKIP_DOTS));
        $pages = 0;

        foreach ($files as $file) {
            $source = (string) file_get_contents((string) $file);

            if (!str_contains($source, 'KunenaRoute::fixMissingItemID()')) {
                continue;
            }

            $pages++;
            $this->assertStringNotContainsString('$getid->id', $source, basename((string) $file));

            // Each method: after an array in $params, the parameters are read only from a new value of it.
            foreach (preg_split('/\n    (?:public|protected|private) function /', $source) as $method) {
                $array = strpos($method, "\$params = [\n");

                if ($array === false) {
                    continue;
                }

                $rest = substr($method, $array + 12);
                $read = strpos($rest, '$params->');

                if ($read !== false) {
                    $this->assertMatchesRegularExpression('/\$params\s*=\s*(?!\[)/', substr($rest, 0, $read), basename((string) $file));
                }
            }
        }

        $this->assertGreaterThan(15, $pages);
    }
}
