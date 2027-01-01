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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Model\RankModel;
use Kunena\Forum\Administrator\Model\SmileyModel;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The form of an emoticon or a rank whose image file is gone keeps that image in its list: the browser showed the first image of the list
 * as the chosen one, and a save of the title stored it.
 */
final class MissingImageOptionTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getSmileyPath')->willReturn('media/kunena/emoticons/');
        $template->method('getRankPath')->willReturn('media/kunena/ranks/');

        $this->saved = [Factory::$application, KunenaConfig::class => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(), KunenaTemplate::class => (new ReflectionProperty(KunenaTemplate::class, '_instances'))->getValue()];
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getInput')->willReturn(new Input([]));
        Factory::$application = $application;
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['template' => 'agora']]));
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['agora' => $template, '' => $template]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$application = $this->saved[0];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved[KunenaConfig::class]);
            (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, $this->saved[KunenaTemplate::class]);
        }
    }

    private function chosen(string $html): array
    {
        preg_match_all('/<option value="([^"]*)"[^>]*selected/', $html, $found);

        return $found[1];
    }

    public function testTheImageOfAnEmoticonStaysChosen(): void
    {
        $model = $this->getMockBuilder(SmileyModel::class)->disableOriginalConstructor()->onlyMethods(['getSmiley'])->getMock();
        $model->expects($this->once())->method('getSmiley')->willReturn((object) ['location' => 'gone-from-the-folder.png']);

        $this->assertSame(['media/kunena/emoticons/gone-from-the-folder.png'], $this->chosen(@$model->getSmileysPaths()));
    }

    public function testTheImageOfARankStaysChosen(): void
    {
        $model = $this->getMockBuilder(RankModel::class)->disableOriginalConstructor()->onlyMethods(['getRank'])->getMock();
        $model->expects($this->once())->method('getRank')->willReturn((object) ['rankImage' => 'gone-from-the-folder.png']);

        $this->assertSame(['media/kunena/ranks/gone-from-the-folder.png'], $this->chosen(@$model->getRanksPaths()));
    }
}
