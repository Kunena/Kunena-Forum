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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * "Show Labels: Custom id" shows the label of a topic. A topic without one had the first label of the list: "Question" stood at every topic.
 */
final class TopicWithoutLabelTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
        \defined('_JEXEC') || \define('_JEXEC', 1);

        $template = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['labels' => 2, 'topicicontype' => '']);
        $template->method('getTopicLabel')->willReturn((object) ['labeltype' => 'primary', 'name' => 'Question']);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn(new Input([]));
        $application->method('getLanguage')->willReturn($language);

        $this->saved = [
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'templates'   => (new ReflectionProperty(KunenaTemplate::class, '_instances'))->getValue(),
            'config'      => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
        ];
        Factory::$application = $application;
        Factory::$language    = $language;
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['agora' => $template, '' => $template]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['template' => 'agora']]));
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, $this->saved['templates']);
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }
    }

    private function render(int $label, int $ordering): string
    {
        $layout = new class () {
            public mixed $topic;

            public mixed $ktemplate;

            public function render(string $file): string
            {
                ob_start();

                include $file;

                return trim((string) ob_get_clean());
            }
        };
        $layout->topic = (object) ['label_id' => $label, 'ordering' => $ordering];

        return $layout->render(Files::path('src/site/template/aurelia/layouts/widget/label/default.php'));
    }

    public function testOnlyATopicWithALabelShowsOne(): void
    {
        $this->assertSame('', $this->render(0, 0));
        $this->assertStringContainsString('badge', $this->render(1, 0));
        $this->assertStringContainsString('badge', $this->render(0, 1));
    }
}
