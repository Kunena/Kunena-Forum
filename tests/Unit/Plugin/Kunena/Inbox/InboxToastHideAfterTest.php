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

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Joomla\Registry\Registry;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxToast;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The option "Hide after (seconds)" of the live notices: 0 keeps a notice, so a missing or wrong value must give the default and
 * never 0.
 */
final class InboxToastHideAfterTest extends UnitTestCase
{
    public function testTheOptionIsInTheSettingsOfThePlugin(): void
    {
        $xml   = simplexml_load_string(Files::read('src/plugins/plg_kunena_inbox/inbox.xml'));
        $field = $xml->xpath('//field[@name="toastInterval"]/following-sibling::field[1]')[0];

        $expected = ['name' => 'toastHideAfter', 'type' => 'number', 'default' => '9', 'min' => '0', 'max' => '300', 'step' => '1', 'showon' => 'toast:1'];

        foreach ($expected as $attribute => $value) {
            $this->assertSame($value, (string) $field[$attribute], $attribute);
        }

        $strings = Files::language('src/plugins/plg_kunena_inbox/language/en-GB/plg_kunena_inbox.sys.ini');

        $this->assertSame('Hide after (seconds)', $strings[(string) $field['label']]);
        $this->assertNotEmpty($strings[(string) $field['description']]);
    }

    public static function times(): array
    {
        return [
            'missing'          => [[], 9000],
            'empty'            => [['toastHideAfter' => ''], 9000],
            'no number'        => [['toastHideAfter' => 'x'], 9000],
            'zero'             => [['toastHideAfter' => 0], 0],
            'zero as text'     => [['toastHideAfter' => '0'], 0],
            'in the range'     => [['toastHideAfter' => 20], 20000],
            'above the range'  => [['toastHideAfter' => 999], 300000],
            'before the range' => [['toastHideAfter' => -5], 0],
        ];
    }

    #[DataProvider('times')]
    public function testTheTimeIsLimited(array $params, int $milliseconds): void
    {
        require_once Files::path('src/plugins/plg_kunena_inbox/src/Helper/InboxToast.php');

        $this->assertSame($milliseconds, InboxToast::hideAfter(new Registry($params)));
    }
}
