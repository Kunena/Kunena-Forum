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
 * The task of the queued mails which stops because the forum has no valid e-mail address says why in the log of the task: the
 * warning of the forum is shown in its debug mode only, so the failure (the mail to the Super Users at every run) gave no reason.
 * (The task sends mails: its code is read.)
 */
final class MailQueueKnockoutReasonTest extends UnitTestCase
{
    public function testTheReasonIsInTheLogOfTheTask(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php'));
        $texts  = Files::read('src/plugins/plg_task_kunena/language/en-GB/plg_task_kunena.ini');

        foreach (['NO_EMAIL' => "Text::_('PLG_TASK_SENDNOTIFICATIONSKUNENA_NO_EMAIL')", 'EMAIL_INVALID' => "Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_EMAIL_INVALID', \$config->email)"] as $key => $text) {
            $this->assertMatchesRegularExpression('/\$this->logTask\(' . preg_quote($text, '/') . ', \'error\'\);\s*return Status::KNOCKOUT;/', $source, $key);
            $this->assertStringContainsString('PLG_TASK_SENDNOTIFICATIONSKUNENA_' . $key . ' = "', $texts, $key);
        }
    }
}
