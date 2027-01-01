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

namespace Kunena\Tests\Unit\Plugin\Task\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The notifications which were sent but could not be marked as sent (the update of the queue failed) are left out of the next
 * batches of the run, as the failed ones: they stayed "not sent", and the task read the same rows again and again until the run
 * was stopped. (The task sends mails: its code is read.)
 */
final class MailQueueMarkFailedTest extends UnitTestCase
{
    public function testTheRowsWhichCouldNotBeMarkedAreLeftOut(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php'));

        $this->assertMatchesRegularExpression(
            '/PLG_TASK_SENDNOTIFICATIONSKUNENA_ERROR_UPDATING[^\n]*\n(\s*\n|\s*\/\/[^\n]*\n)*\s*\$failedIds\s*= array_merge\(\$failedIds, array_map\(intval\(\.\.\.\), \$processedIds\)\);\s*\$processedIds\s*= \[\];/',
            $source,
        );
    }
}
