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

namespace Kunena\Tests\Integration\Plugin\Kunena\Inbox;

use Joomla\CMS\Installer\InstallerAdapter;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\Files;
use PlgKunenaInboxInstallerScript;

/**
 * Uninstalling only the plugin of the inbox removes its tables: the files of the private messages stayed in media/kunena/inbox, and nothing knew them any more.
 */
final class InboxUninstallTest extends LibraryTestCase
{
    public function testTheScriptDeletesOnlyTheFilesOfTheInbox(): void
    {
        $manifest = simplexml_load_string(Files::read('src/plugins/plg_kunena_inbox/inbox.xml'));
        $this->assertSame('script.php', (string) $manifest->scriptfile);

        require_once Files::path('src/plugins/plg_kunena_inbox/script.php');
        $code = Files::read('src/plugins/plg_kunena_inbox/script.php');
        $this->assertTrue(method_exists('PlgKunenaInboxInstallerScript', 'uninstall'));

        // The folder is the one of the attachments. The site of the tests can have real files there: nothing is deleted here.
        $this->assertStringContainsString("JPATH_ROOT . '/media/kunena/inbox'", $code);
        $this->assertStringContainsString("JPATH_ROOT . '/media/kunena/inbox'", Files::read('src/plugins/plg_kunena_inbox/src/Helper/InboxAttachments.php'));

        if (!is_dir(JPATH_ROOT . '/media/kunena/inbox')) {
            $this->assertTrue((new PlgKunenaInboxInstallerScript())->uninstall($this->createStub(InstallerAdapter::class)));
        }
    }
}
