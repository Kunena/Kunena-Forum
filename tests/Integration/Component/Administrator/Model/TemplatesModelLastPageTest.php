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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Kunena\Forum\Administrator\Controller\TemplatesController;
use Kunena\Forum\Administrator\Model\TemplatesModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The only template of the last page was uninstalled: the list was empty, and stayed so.
 */
final class TemplatesModelLastPageTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TemplatesController::class;
    }

    public function testAPageBeyondTheEndIsTheLastOne(): void
    {
        \defined('KPATH_SITE') or \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');

        $model = (new ReflectionClass(TemplatesModel::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(TemplatesModel::class, '__state_set'))->setValue($model, true);
        $model->setState('list.limit', 1);
        $model->setState('list.start', 99);

        $this->assertCount(1, $model->getTemplates());
        $this->assertSame((int) $model->getState('list.total') - 1, $model->getState('list.start'));
    }
}
