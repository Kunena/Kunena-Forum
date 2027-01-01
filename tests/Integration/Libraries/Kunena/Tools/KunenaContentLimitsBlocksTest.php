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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaContentLimits;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The attachments over the limits on a forum with many of them: all the rows were loaded at once, and with 100,000 attachments or more
 * PHP ran out of memory (also on the page "Health", which counts them).
 */
final class KunenaContentLimitsBlocksTest extends LibraryTestCase
{
    protected array $settings = ['imageTypes' => 'jpg', 'fileTypes' => 'zip', 'imageSize' => 100, 'fileSize' => 100, 'maxSig' => 0];

    public function testTheAttachmentsAreReadInBlocks(): void
    {
        $driver = $this->getDBDriver();
        $digits = '(SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9)';
        // Not with insertRow(): the next test which uses the table has to find it empty.
        DBTestHelper::markDirty('#__kunena_attachments');
        // 12,000 files, each third of a type which is not allowed.
        $driver->setQuery(
            "INSERT INTO #__kunena_attachments (id, mesid, userid, size, folder, filetype, filename, filename_real)
            SELECT nr, 1, 42, 10, 'media/kunena/attachments/42', 'application/octet-stream', CONCAT('a-long-name-of-a-file-', nr, IF(nr % 3 = 0, '.exe', '.zip')), ''
            FROM (SELECT 1 + a.n + 10 * b.n + 100 * c.n + 1000 * d.n + 10000 * e.n AS nr FROM $digits a, $digits b, $digits c, $digits d, (SELECT 0 n UNION SELECT 1) e) numbers
            WHERE nr <= 12000",
        )->execute();

        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $found  = KunenaContentLimits::findOnSite();
        $used   = memory_get_peak_usage() - $before;

        $this->assertSame(4000, $found['attachmentsTotal']);
        $this->assertSame(range(12000, 12000 - 199 * 3, -3), array_column($found['attachments'], 'id'));
        $this->assertLessThan(5 * 1024 * 1024, $used);
    }
}
