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

namespace Kunena\Tests\Unit\Libraries\Kunena\Layout;

use Error;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A layout which stops with an error of PHP (a TypeError of a plugin, a missing class) closes its output buffer, as it does with
 * an exception. It stayed open: the page around the layout lost what it had printed before it.
 */
final class KunenaLayoutErrorBufferTest extends UnitTestCase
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

    /**
     * The error of a layout which is printed is in the log of Kunena (the category which KunenaForum::setup() writes): it was in none.
     */
    public function testTheErrorOfAPrintedLayoutIsInTheLogOfKunena(): void
    {
        file_put_contents($this->folder . '/default.php', '<?php throw new Exception("broken");');

        $logged  = [];
        $loggers = new ReflectionProperty(Log::class, 'instance');
        $before  = $loggers->getValue();
        $loggers->setValue(null, null);
        Log::addLogger(['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$logged): void {
            $logged[] = $entry->message;
        }], Log::ALL, ['kunena']);

        try {
            $html = (string) self::bare(KunenaLayout::class, ['_name' => 'Broken', 'includePaths' => [$this->folder]]);
        } finally {
            $loggers->setValue(null, $before);
        }

        $this->assertStringContainsString('Rendering Error', $html);
        $this->assertCount(1, $logged);
        $this->assertStringContainsString('broken', $logged[0]);
    }
}
