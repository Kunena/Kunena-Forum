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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Model\TemplateModel;
use Kunena\Forum\Administrator\Model\TemplatesModel;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * The pages of the list of the templates: every filter which was not in the request set the page back to the first one.
 */
final class TemplatesModelPageTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $this->application = Factory::$application;
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;

        parent::tearDown();
    }

    public static function models(): array
    {
        return [[TemplatesModel::class], [TemplateModel::class]];
    }

    #[DataProvider('models')]
    public function testOnlyAFilterOfTheRequestGoesBackToTheFirstPage(string $class): void
    {
        $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        foreach ([[['limitstart' => 20], 20, 20], [['limitstart' => 20, 'limit' => 20], 20, 20], [['limitstart' => 20, 'limit' => 50], 50, 0]] as [$request, $limit, $start]) {
            $input       = new Input($request);
            $application = $this->createStub(AdministratorApplication::class);
            $application->method('getInput')->willReturn($input);
            $application->method('getUserState')->willReturn(20);
            Factory::$application = $application;

            $this->assertSame($limit, $model->getUserStateFromRequest('list.limit', 'limit', 20, 'int'));
            $this->assertSame($start, $input->getInt('limitstart'), json_encode($request));
        }
    }
}
