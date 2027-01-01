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

namespace Kunena\Tests\Integration\Libraries\Kunena\Html;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * A smiley whose picture is not there (deleted by FTP, or a file of the folder which is no picture, which the backend lets choose)
 * is listed like the others: the size of each picture was read for nothing (it was never used), and the exception of the missing
 * one made every page with an editor (a new topic, a reply) an error page.
 */
final class KunenaParserEmoticonsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getInput')->willReturn(new Input([]));

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['template' => 'emoticonstest']);

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getSmileyPath')->willReturnCallback(static fn ($file): string => sys_get_temp_dir() . '/no-such-folder/' . $file);

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'templates'   => $this->replace(KunenaTemplate::class, '_instances', ['emoticonstest' => $template]),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;

        $this->insertRows('#__kunena_smileys', [
            ['id' => 1, 'code' => ':)', 'location' => 'smile.png', 'emoticonbar' => 1, 'ordering' => 1],
            ['id' => 2, 'code' => ':(', 'location' => 'sad.png', 'emoticonbar' => 1, 'ordering' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaTemplate::class, '_instances', $this->saved['templates']);
        }

        parent::tearDown();
    }

    public function testASmileyWithoutItsPictureIsListed(): void
    {
        $this->assertSame([':)' => 'smile.png', ':(' => 'sad.png'], KunenaParser::getEmoticons(0, 1, 0));
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }
}
