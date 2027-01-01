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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The plugins which a forum chooses to use are off after a fresh install: Joomla installs a plugin disabled, so none of them
 * may switch itself on in its installer script (the permissions by rank did).
 */
final class OptionalPluginsOffOnInstallTest extends TestCase
{
    public static function plugins(): array
    {
        return [
            'Kunena - ACL (Permission by Rank)'  => ['plg_kunena_acl', 'acl.xml'],
            'Kunena - Location of the IP address' => ['plg_kunena_geoip', 'geoip.xml'],
            'Kunena - Inbox'                      => ['plg_kunena_inbox', 'inbox.xml'],
            'Kunena - Reports in a category'      => ['plg_kunena_reports', 'reports.xml'],
            'Web Services - Kunena Forum'         => ['plg_webservices_kunena', 'kunena.xml'],
        ];
    }

    #[DataProvider('plugins')]
    public function testThePluginDoesNotSwitchItselfOnWhenItIsInstalled(string $folder, string $manifest): void
    {
        $xml = Files::read('src/plugins/' . $folder . '/' . $manifest);

        if (!preg_match('#<scriptfile>([^<]+)</scriptfile>#', $xml, $match)) {
            $this->addToAssertionCount(1);

            return;
        }

        $script = Files::read('src/plugins/' . $folder . '/' . trim($match[1]));

        $this->assertDoesNotMatchRegularExpression('/enabled[\'"`]?\)?\s*\.\s*[\'"]\s*=\s*1|enablePlugin\(/', $script);
    }
}
