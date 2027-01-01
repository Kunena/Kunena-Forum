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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use stdClass;

/**
 * The label of a topic is a label also when the labels file of the template cannot be read, or the labels are off: the methods
 * say they return one (stdClass) and ended without a return, which PHP stops with "Return value must be of type stdClass, none
 * returned".
 */
final class KunenaTemplateLabelTest extends UnitTestCase
{
    public function testAnUnreadableLabelsFileGivesAnEmptyLabel(): void
    {
        $this->requireJoomla();

        // loadXmlFileCached() gives false for a file which is missing or broken.
        $label = self::bare(KunenaTemplate::class)->get_xml_label(false, 3);

        $this->assertInstanceOf(stdClass::class, $label);
        $this->assertSame(0, $label->id);
        $this->assertSame('', $label->name);
        $this->assertSame('', $label->labeltype);
    }

    public function testNoLabelWhenTheLabelsAreOff(): void
    {
        $this->requireJoomla();

        $label = self::bare(KunenaTemplate::class, ['params' => new Registry(['labels' => 0])])->getTopicLabel(new stdClass());

        $this->assertSame(0, $label->id);
        $this->assertSame('', $label->name);
    }
}
