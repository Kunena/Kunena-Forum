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
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The column with the type of an attachment has its length of a new installation after the update to 8.0: sites which had an early build of 6.0.9
 * kept varchar(20), and a .docx (71 characters) could not be uploaded.
 */
final class UpgradeAttachmentTypeTest extends UnitTestCase
{
    public function testTheUpdateGivesTheColumnItsLength(): void
    {
        $this->assertMatchesRegularExpression('/`filetype`\s+varchar\(100\)\s+NOT NULL/', Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql'));

        $block = simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//version[@version="8.0.0-RC2-DEV"]/query');
        $steps = implode("\n", array_map(strval(...), $block));

        $this->assertMatchesRegularExpression('/UPDATE `#__kunena_attachments` SET `filetype` = \'\' WHERE `filetype` IS NULL.*MODIFY `filetype` varchar\(100\) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL/s', $steps);
    }
}
