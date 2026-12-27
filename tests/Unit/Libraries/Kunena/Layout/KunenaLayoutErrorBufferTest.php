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

namespace Kunena\Tests\Unit\Libraries\Kunena\Layout;

use Error;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A layout which stops with an error of PHP (a TypeError of a plugin, a missing class) closes its output buffer, as it does with
 * an exception. It stayed open: the page around the layout lost what it had printed before it.
 */
class KunenaLayoutErrorBufferTest extends UnitTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        $this->folder = sys_get_temp_dir() . '/kunena-layout-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        file_put_contents($this->folder . '/default.php', '<?php echo "half"; throw new Error("broken");');
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            unlink($this->folder . '/default.php');
            rmdir($this->folder);
        }

        parent::tearDown();
    }

    public function testAnErrorClosesTheOutputBufferOfTheLayout(): void
    {
        $layout = self::bare(KunenaLayout::class, ['_name' => 'Broken', 'includePaths' => [$this->folder]]);
        $level  = ob_get_level();
        $error  = null;

        try {
            $layout->render();
        } catch (Error $e) {
            $error = $e;
        }

        $after = ob_get_level();

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        $this->assertSame('broken', $error?->getMessage());
        $this->assertSame($level, $after);
    }
}
