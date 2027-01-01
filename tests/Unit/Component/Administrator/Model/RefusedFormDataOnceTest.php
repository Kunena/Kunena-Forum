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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Model\BadgesModel;
use Kunena\Forum\Administrator\Model\SocialsModel;
use Kunena\Forum\Administrator\Model\TemplateModel;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * What was typed before a refused save is shown once: who left the page by the menu saw it the next time as if it was saved.
 */
final class RefusedFormDataOnceTest extends UnitTestCase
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

    #[TestWith([BadgesModel::class, 'badges', ['badges' => [['title' => 'refused']]], ['badges' => [['title' => 'refused']]]])]
    #[TestWith([SocialsModel::class, 'socials', ['socials' => [['title' => 'refused']]], ['socials' => [['title' => 'refused']]]])]
    #[TestWith([TemplateModel::class, 'template', ['template' => 'mytemplate', 'params' => ['avatarType' => 'x']], ['avatarType' => 'x']])]
    public function testTheRefusedValuesAreShownOnce(string $class, string $name, array $stored, array $expected): void
    {
        $state = ["com_kunena.edit.$name.data" => $stored];
        $app   = $this->createStub(CMSApplication::class);
        $app->method('getUserState')->willReturnCallback(static function ($key, $default = null) use (&$state) {
            return $state[$key] ?? $default;
        });
        $app->method('setUserState')->willReturnCallback(static function ($key, $value) use (&$state): void {
            $state[$key] = $value;
        });
        Factory::$application = $app;

        $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($model, 'state'))->setValue($model, new Registry(['template' => 'mytemplate']));
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);

        $this->assertSame($expected, (new ReflectionMethod($model, 'loadFormData'))->invoke($model));
        $this->assertNull($state["com_kunena.edit.$name.data"]);
    }
}
