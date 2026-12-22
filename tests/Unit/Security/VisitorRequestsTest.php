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

namespace Kunena\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Two requests of a visitor: the task of the sample data (com_ajax runs on the site too, and every visitor has a token) and the
 * field of the order of the user list, which went into the SQL as it came.
 */
class VisitorRequestsTest extends TestCase
{
    private static function method(string $file, string $name): string
    {
        $code = file_get_contents(__DIR__ . '/../../../src/' . $file);

        preg_match('/function ' . $name . '\(.*?^    }/ms', $code, $match);

        return $match[0] ?? '';
    }

    public function testTheSampleDataIsForTheAdministratorsInTheBackend(): void
    {
        $task  = self::method('plugins/plg_sampledata_kunena/src/Extension/Kunena.php', 'onAjaxSampledataApplyStep1');
        $check = strpos($task, "if (!\$app->isClient('administrator') || !\$app->getIdentity()->authorise('core.manage', 'com_kunena'))");

        $this->assertIsInt($check);
        $this->assertLessThan(strpos($task, 'enablePlugin('), $check);
        $this->assertLessThan(strpos($task, 'installSampleData('), $check);
    }

    public function testTheOrderOfTheUserListIsAFieldOfTheList(): void
    {
        $state = self::method('site/src/Model/UserModel.php', 'populateState');
        $check = strpos($state, '!\in_array($value, $fields, true)');

        $this->assertIsInt($check);
        $this->assertLessThan(strpos($state, "setState('list.ordering'"), $check);
        $this->assertMatchesRegularExpression('/if \(\$this->me->isModerator\(\)\) \{\s+\$fields\[\] = \'email\';/', $state, 'The e-mail addresses are for the moderators');
    }
}
