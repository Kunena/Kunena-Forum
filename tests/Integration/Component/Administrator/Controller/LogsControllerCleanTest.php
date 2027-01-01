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

use Kunena\Forum\Administrator\Controller\LogsController;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Clean entries" of the logs keeps the changes of the settings, the entries of the page Settings history, as the tool Data retention does.
 */
final class LogsControllerCleanTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected function controller(): string
    {
        return LogsController::class;
    }

    public function testTheChangesOfTheSettingsAreKept(): void
    {
        $this->user(self::ADMIN);

        foreach ([1 => [KunenaLog::LOG_POST_EDIT, 1000], 2 => [KunenaLog::LOG_CONFIG_EDIT, 1000], 3 => [KunenaLog::LOG_POST_EDIT, time()]] as $id => [$operation, $time]) {
            $this->insertRow('#__kunena_logs', [
                'id'   => $id, 'type' => KunenaLog::TYPE_ACTION, 'user_id' => self::ADMIN, 'category_id' => 0, 'topic_id' => 0, 'target_user' => 0,
                'time' => $time, 'ip' => '', 'operation' => $operation, 'data' => '{}',
            ]);
        }

        $this->runTask('clean', self::ADMIN, ['clean_days' => 30], 'post', 'administrator');

        $this->assertSame([2, 3], array_column($this->fetchAll('SELECT id FROM #__kunena_logs ORDER BY id'), 'id'));
    }
}
