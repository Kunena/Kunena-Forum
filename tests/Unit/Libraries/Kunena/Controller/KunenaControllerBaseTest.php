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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Controller\KunenaControllerBase;
use Kunena\Tests\Unit\UnitTestCase;
use UnexpectedValueException;

/**
 * The options of a display controller, and a controller which is kept (serialized) and read back.
 */
final class KunenaControllerBaseTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        $this->application    = Factory::$application;
        Factory::$application = $this->createStub(CMSApplicationInterface::class);
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;

        parent::tearDown();
    }

    private function controller(?Input $input, mixed $options = null): KunenaControllerBase
    {
        return new class ($input, Factory::$application, $options) extends KunenaControllerBase {
            public function execute()
            {
                return null;
            }
        };
    }

    public function testTheOptionsAreAlwaysARegistry(): void
    {
        $registry = new Registry(['a' => 1]);

        $this->assertSame([], $this->controller(new Input([]))->getOptions()->toArray());
        $this->assertSame(['a' => 2], $this->controller(new Input([]), ['a' => 2])->getOptions()->toArray());
        $this->assertSame($registry, $this->controller(new Input([]), $registry)->getOptions());
        $this->assertSame([], $this->controller(new Input([]), $registry)->resetOptions()->getOptions()->toArray());
    }

    public function testAKeptControllerComesBackWithItsInputAndOptions(): void
    {
        $kept = $this->controller(new Input(['id' => 5]), ['a' => 2])->serialize();
        $read = $this->controller(new Input([]))->unserialize($kept);

        $this->assertSame(5, $read->getInput()->getInt('id'));
        $this->assertSame(2, $read->getOptions()->get('a'));
        $this->assertSame(Factory::$application, $read->getApplication());
    }

    public function testAStateWithoutAnInputIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->controller(new Input([]))->unserialize(serialize(['input' => 'x', 'options' => null]));
    }
}
