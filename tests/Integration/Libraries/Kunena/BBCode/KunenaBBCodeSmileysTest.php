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

namespace Kunena\Tests\Integration\Libraries\Kunena\BBCode;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionProperty;

/**
 * The parser shows the emoticons of the forum, and no built-in code of the parser (":/", ":-D", "D:"): Kunena does not have their pictures, so a post had broken images.
 */
final class KunenaBBCodeSmileysTest extends LibraryTestCase
{
    protected array $settings = ['template' => 'agora', 'debug' => 0, 'fallbackEnglish' => 0];

    private function smileys(string $disabled): array
    {
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => $disabled]);
        $template->method('getSmileyPath')->willReturnArgument(0);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template, '' => $template]);
        $this->user(42);
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(42));

        $parser = new KunenaBBCode();

        return [(new ReflectionProperty($parser, 'smileys'))->getValue($parser), $parser->GetEnableSmileys()];
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $this->replace(Uri::class, 'root', ['prefix' => 'https://example.org', 'path' => '']);
        $before      = Factory::$application;
        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn(new Input([]));
        $application->method('getLanguage')->willReturn(Factory::$language);
        $application->method('getDispatcher')->willReturn($before->getDispatcher());
        Factory::$application = $application;

        $this->insertRow('#__kunena_smileys', ['id' => 1, 'code' => ':)', 'location' => 'smile.png', 'emoticonbar' => 1, 'ordering' => 1]);
    }

    public function testOnlyTheEmoticonsOfTheForum(): void
    {
        $this->assertSame([[':)' => 'smile.png'], true], $this->smileys('0'));
    }

    public function testNoneWhenTheyAreTurnedOff(): void
    {
        $this->assertSame([[], false], $this->smileys('1'));
    }
}
