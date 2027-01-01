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

namespace Kunena\Tests\Unit\Component\Administrator\Config;

use Joomla\CMS\Form\Rule\NumberRule;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The numbers of the settings have a range (min, max), which only the browser applied: Joomla checks a field with the rule of its
 * "validate" attribute only. A request saved 0 messages per page (all on one page, and a division by zero in the old views) or
 * a batch of 0 mails (the whole queue at once).
 */
final class ConfigNumberRangesTest extends UnitTestCase
{
    public function testEveryBoundedNumberIsValidated(): void
    {
        $xml = simplexml_load_file(\dirname(__DIR__, 5) . '/src/admin/config.xml');

        $this->assertNotFalse($xml);

        $fields = $xml->xpath('//field[@type="number"][@min or @max]');

        $this->assertNotEmpty($fields);

        foreach ($fields as $field) {
            $this->assertSame('number', (string) $field['validate'], (string) $field['name']);
        }
    }

    public function testTheSaveRefusesANumberOutOfItsRange(): void
    {
        $this->requireJoomla();

        // The rule which the attribute names, with the range of the field (the form needs a whole application to run).
        $element = simplexml_load_file(\dirname(__DIR__, 5) . '/src/admin/config.xml')->xpath('//field[@name="messagesPerPage"]')[0];
        $rule    = new NumberRule();

        $this->assertSame('number', (string) $element['validate']);
        $this->assertFalse($rule->test($element, 0));
        $this->assertTrue($rule->test($element, 6));
    }

    /**
     * A grace time of 0 is no grace (KunenaMessage::authoriseEditTime() has a branch for it), as Kunena 5 and 6 saved it: the minimum
     * of 1 refused it, and a site which had it could save none of its settings any more (the range is checked at the save).
     */
    public function testAGraceTimeOfZeroIsAccepted(): void
    {
        $this->requireJoomla();

        $element = simplexml_load_file(\dirname(__DIR__, 5) . '/src/admin/config.xml')->xpath('//field[@name="userEditTimeGrace"]')[0];

        $this->assertTrue((new NumberRule())->test($element, '0'));
    }

    /**
     * The edit time is in seconds (KunenaMessage::authoriseEditTime() adds it to the time of the post): its maximum of 999 allowed
     * 16 minutes only, and a site which allowed an hour or a day could save none of its settings any more. A day, a week and a
     * month are accepted.
     */
    public function testTheEditTimeAcceptsADayAWeekAndAMonth(): void
    {
        $this->requireJoomla();

        $element = simplexml_load_file(\dirname(__DIR__, 5) . '/src/admin/config.xml')->xpath('//field[@name="userEditTime"]')[0];

        foreach (['3600', '86400', '604800', '2592000'] as $seconds) {
            $this->assertTrue((new NumberRule())->test($element, $seconds), $seconds);
        }
    }

    /**
     * The maximum size of an image is only the limit to which a larger upload is downsized: a site sets a large one (80000) not to
     * downsize its images, and the maximum of 9999 refused it, so that the site could save none of its settings any more (the
     * field is hidden when the uploads of images are off, so the admin did not even see which value to change).
     */
    public function testTheMaximumImageSizeAcceptsALargeLimit(): void
    {
        $this->requireJoomla();

        $xml = simplexml_load_file(\dirname(__DIR__, 5) . '/src/admin/config.xml');

        foreach (['imageWidth', 'imageHeight'] as $name) {
            $element = $xml->xpath('//field[@name="' . $name . '"]')[0];

            $this->assertTrue((new NumberRule())->test($element, '80000'), $name);
            $this->assertFalse((new NumberRule())->test($element, '-1'), $name);
        }
    }
}
