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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * Tools > Database tables: a table which the database refuses to optimize was counted as optimized. Here it is a view, which has no table
 * of its own to optimize.
 */
final class ToolsControllerDatabaseTablesTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected function controller(): string
    {
        return ToolsController::class;
    }

    public function testATableWhichIsRefusedIsNotCounted(): void
    {
        \defined('KPATH_ADMIN') || \define('KPATH_ADMIN', \dirname(__DIR__, 5) . '/src/admin');
        $this->user(self::ADMIN);
        $this->superUsers = [self::ADMIN];
        $db               = $this->getDBDriver();
        $view             = $db->getPrefix() . 'kunena_refused';
        $db->setQuery("CREATE OR REPLACE VIEW `$view` AS SELECT 1 AS id")->execute();

        try {
            $this->runTask('databaseTables', self::ADMIN, ['operation' => 'analyze', 'tables' => [$view]], 'post', 'administrator');
        } finally {
            $db->setQuery("DROP VIEW `$view`")->execute();
        }

        $this->assertSame(['error'], array_column($this->messages, 1));
        $this->assertStringContainsString($view, $this->messages[0][0]);
    }
}
