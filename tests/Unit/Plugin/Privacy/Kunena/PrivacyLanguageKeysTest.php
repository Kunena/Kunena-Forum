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

namespace Kunena\Tests\Unit\Plugin\Privacy\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The texts of the privacy plugin are its own keys, with their English text in its language file: the refusal to remove the data
 * of a super user was a key of Joomla's plugin "Privacy - User Accounts", which shows as the key when that plugin is disabled (its
 * language file is then not loaded).
 */
final class PrivacyLanguageKeysTest extends UnitTestCase
{
    public function testEveryTextIsAKeyOfThePlugin(): void
    {
        $source = Files::read('src/plugins/plg_privacy_kunena/src/Extension/Kunena.php');
        $ini    = Files::read('src/plugins/plg_privacy_kunena/language/en-GB/plg_privacy_kunena.ini');

        preg_match_all("/Text::(?:_|sprintf)\('([A-Z0-9_]+)'/", $source, $m);

        $this->assertNotEmpty($m[1]);

        foreach (array_unique($m[1]) as $key) {
            $this->assertStringStartsWith('PLG_PRIVACY_KUNENA_', $key);
            $this->assertMatchesRegularExpression('/^' . $key . '\s*=/m', $ini, $key);
        }
    }
}
