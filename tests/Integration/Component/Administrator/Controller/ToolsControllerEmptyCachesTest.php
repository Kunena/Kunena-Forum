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

namespace Kunena\Forum\Libraries\Tools {
    use Kunena\Tests\Integration\Component\Administrator\Controller\ToolsControllerEmptyCachesTest;

    // While the test runs, no folder is there: the caches of the site are not touched.
    function is_dir(string $dir): bool
    {
        if (!ToolsControllerEmptyCachesTest::$noFolders) {
            return \is_dir($dir);
        }

        ToolsControllerEmptyCachesTest::$looked[] = $dir;

        return false;
    }
}

namespace Kunena\Tests\Integration\Component\Administrator\Controller {
    use Kunena\Forum\Administrator\Controller\ToolsController;
    use Kunena\Tests\Integration\Component\ControllerTestCase;
    use Throwable;

    /**
     * The tool "Empty the caches" with nothing ticked: it emptied all the caches, as the library takes no name as all the folders.
     */
    final class ToolsControllerEmptyCachesTest extends ControllerTestCase
    {
        private const int ADMIN = 10;

        public static bool $noFolders = false;

        public static array $looked = [];

        protected function controller(): string
        {
            return ToolsController::class;
        }

        public function testNothingTickedEmptiesNothing(): void
        {
            \defined('KPATH_ADMIN') || \define('KPATH_ADMIN', \dirname(__DIR__, 5) . '/src/admin');
            $this->user(self::ADMIN);
            $this->superUsers = [self::ADMIN];
            self::$noFolders  = true;

            try {
                $this->runTask('emptyCaches', self::ADMIN, [], 'post', 'administrator');
            } catch (Throwable) {
                // The message of the emptied caches needs a whole language: what was emptied is looked at below.
            } finally {
                self::$noFolders = false;
            }

            $this->assertSame([], self::$looked);
            $this->assertOnlyMessage('JLIB_HTML_PLEASE_MAKE_A_SELECTION_FROM_THE_LIST', 'warning');
        }
    }
}
