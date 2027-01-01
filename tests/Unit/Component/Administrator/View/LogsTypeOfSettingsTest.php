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

namespace Kunena\Tests\Unit\Component\Administrator\View;

use Kunena\Forum\Administrator\View\Logs\HtmlView;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * A change of the settings is in the logs of the backend with the type 0 (KunenaSettingsHistory): the list showed "???" for it, and
 * the filter by type did not have it.
 */
final class LogsTypeOfSettingsTest extends UnitTestCase
{
    public function testEveryTypeOfTheLogHasAName(): void
    {
        $this->requireJoomla();

        $view = (new ReflectionClass(HtmlView::class))->newInstanceWithoutConstructor();

        foreach ((new ReflectionClass(KunenaLog::class))->getConstants() as $name => $type) {
            if (str_starts_with($name, 'TYPE_')) {
                $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $view->getType($type), $name);
            }
        }
    }

    public function testTheFilterHasTheSameTypes(): void
    {
        $this->requireJoomla();

        $view  = (new ReflectionClass(HtmlView::class))->newInstanceWithoutConstructor();
        $form  = simplexml_load_string(Files::read('src/admin/forms/filter_logs.xml'));
        $types = [];

        foreach ($form->xpath('//field[@name="type"]/option[@value!=""]') as $option) {
            $types[(int) $option['value']] = (string) $option;
        }

        $this->assertSame([0 => 'ADM', 1 => 'MOD', 2 => 'ACT', 3 => 'ERR', 4 => 'REP'], $types);

        foreach ($types as $type => $name) {
            $this->assertSame($name, $view->getType($type));
        }
    }

    public function testTheQueryTakesTheTypeNullAsAFilter(): void
    {
        $this->assertMatchesRegularExpression(
            '/\$type = \$this->getState\(\'filter\.type\'\);\s+if \(is_numeric\(\$type\)\) \{\s+\$query->where\(\$db->quoteName\(\'kl\.type\'\) \. \' = \' \. \(int\) \$type\);/',
            Files::read('src/admin/src/Model/LogsModel.php'),
        );
    }
}
