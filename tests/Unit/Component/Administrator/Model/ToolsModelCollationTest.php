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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Administrator\Model\ToolsModel;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The system report checks the collation of the fields: it left out the texts of the posts (a mediumtext), and told that all are correct.
 */
final class ToolsModelCollationTest extends UnitTestCase
{
    private function report(string $type, string $collation): string
    {
        $db = $this->createStub(DatabaseDriver::class);
        $db->method('getTableList')->willReturn(['jos_kunena_messages_text']);
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('loadObjectList')->willReturn([(object) ['Field' => 'message', 'Type' => $type, 'Collation' => $collation]]);

        $model = new class ($db) extends ToolsModel {
            public function __construct(private readonly DatabaseInterface $driver)
            {
            }

            protected function getDatabase(): DatabaseInterface
            {
                return $this->driver;
            }

            public function report(): string
            {
                return $this->internalGetTablesCollation();
            }
        };

        return $model->report();
    }

    public function testEveryTextIsChecked(): void
    {
        $this->requireJoomla();

        foreach (['varchar(255)', 'text', 'mediumtext', 'longtext'] as $type) {
            $this->assertStringContainsString('wrong collation of type utf8mb3_general_ci', $this->report($type, 'utf8mb3_general_ci'), $type);
            $this->assertStringContainsString('are correct', $this->report($type, 'utf8mb4_unicode_ci'), $type);
        }
    }
}
