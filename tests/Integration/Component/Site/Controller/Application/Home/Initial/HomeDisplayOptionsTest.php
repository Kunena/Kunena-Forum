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

namespace Kunena\Tests\Integration\Component\Site\Controller\Application\Home\Initial;

use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Site\Controller\Application\Home\Initial\HomeDisplay;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Joomla keeps the options of the home menu item for the whole request: the page behind it did not get its own, so a custom page was empty and the
 * recent topics had the categories of the configuration.
 */
final class HomeDisplayOptionsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheDefaultPageHasItsOwnOptions(): void
    {
        $params = new Registry(['page_title' => 'Forum', 'topics_categories' => '']);
        $app    = new readonly class ($params) {
            public function __construct(private Registry $params)
            {
            }

            public function getParams(): Registry
            {
                return $this->params;
            }
        };
        $item    = new MenuItem(['id' => 103, 'query' => ['view' => 'misc'], 'params' => new Registry(['body' => 'Welcome', 'page_title' => ''])]);
        $display = (new ReflectionClass(HomeDisplay::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(HomeDisplay::class, 'app'))->setValue($display, $app);
        (new ReflectionProperty(HomeDisplay::class, 'input'))->setValue($display, new Input([]));

        (new ReflectionMethod(HomeDisplay::class, 'showDefaultPage'))->invoke($display, $this->createStub(AbstractMenu::class), $item);

        $this->assertSame('Welcome', $params->get('body'));
        $this->assertSame('Forum', $params->get('page_title'));
    }
}
