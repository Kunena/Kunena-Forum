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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaPermissionCheck;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Permission checker" checks actions which the categories know.
 */
final class KunenaPermissionCheckTest extends UnitTestCase
{
    public function testTheActionsOfTheCheckerAreActionsOfTheCategories(): void
    {
        $this->requireJoomla();

        $rules = KunenaPermissionCheck::rules();

        foreach (array_keys(KunenaPermissionCheck::ACTIONS) as $action) {
            $this->assertArrayHasKey($action, $rules, $action);
        }
    }

    /**
     * Each rule of the checked actions has its text: the rule Upload became UploadImage and UploadFile, and the page showed their
     * keys (COM_KUNENA_TOOLS_PERMS_RULE_UPLOADIMAGE) for the two actions of the attachments.
     */
    public function testEachRuleHasItsText(): void
    {
        $this->requireJoomla();

        $ini   = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/admin/language/en-GB/com_kunena.views.ini');
        $rules = KunenaPermissionCheck::rules();

        foreach (array_keys(KunenaPermissionCheck::ACTIONS) as $action) {
            foreach ($rules[$action] as $rule) {
                $key = 'COM_KUNENA_TOOLS_PERMS_RULE_' . strtoupper($rule);
                $this->assertMatchesRegularExpression('/^' . $key . ' = /m', $ini, "$action: $key");
            }
        }
    }
}
