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

namespace Kunena\Tests\Unit\Component\Site\Template\Agora;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Registry\Registry;
use Kunena\Tests\Unit\UnitTestCase;
use KunenaScssPhp\ScssPhp\Compiler;
use KunenaTemplateAgora;
use KunenaTemplateAurelia;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * What initialize() of Agora and of Aurelia loads of Bootstrap: Agora leaves the style sheet of Joomla out on Cassiopeia (or a child
 * of it), Aurelia keeps it, and both always load the scripts. And the variables of Agora for the components of Bootstrap have the
 * names of Cassiopeia (without bs-) too, whose build did not read them: a tooltip was 200px wide, the bars of a poll were navy.
 */
final class AgoraBootstrapCssTest extends UnitTestCase
{
    private const array SCRIPTS = ['dropdown', 'tooltip', 'collapse', 'offcanvas', 'alert'];

    private mixed $application = null;

    private mixed $bootstrap = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_SITE')) {
            \define('KPATH_SITE', \dirname(__DIR__, 6) . '/src/site');
        }

        require_once \dirname(__DIR__, 6) . '/src/site/template/agora/template.php';

        $this->application = Factory::$application;
        $this->bootstrap   = HTMLHelper::getServiceRegistry()->getService('bootstrap');
    }

    protected function tearDown(): void
    {
        if ($this->bootstrap) {
            Factory::$application = $this->application;
            HTMLHelper::getServiceRegistry()->register('bootstrap', $this->bootstrap, true);
        }
    }

    /**
     * What initialize() of a template asks of Bootstrap: it is stopped at the first script of the forum, which comes after it.
     *
     * @param   KunenaTemplateAurelia  $template      the template of the forum
     * @param   string                 $siteTemplate  the site template
     * @param   string                 $parent        the parent of the site template
     *
     * @return  string[]
     */
    private function loaded(KunenaTemplateAurelia $template, string $siteTemplate, string $parent): array
    {
        $application = $this->createStub(CMSApplication::class);
        $application->method('getTemplate')->willReturn((object) ['template' => $siteTemplate, 'parent' => $parent]);
        Factory::$application = $application;

        $recorder = new class () {
            /** @var string[] */
            public array $calls = [];

            public function __call(string $name, array $arguments): void
            {
                $this->calls[] = $name;
            }
        };
        HTMLHelper::getServiceRegistry()->register('bootstrap', $recorder, true);

        try {
            $template->initialize();
            $this->fail('The first script of the forum was not added.');
        } catch (RuntimeException $e) {
            $this->assertSame('dialog.js', $e->getMessage());
        }

        return $recorder->calls;
    }

    private static function agora(string $bootstrap = '1'): KunenaTemplateAurelia
    {
        $template = new class () extends KunenaTemplateAgora {
            public function __construct()
            {
            }

            public function compileScss(string $inputFile, string $outputFile): void
            {
            }

            public function addScript(string $filename, $options = [], $attribs = []): never
            {
                throw new RuntimeException($filename);
            }
        };
        $template->name   = 'agora';
        $template->params = new Registry(['bootstrap' => $bootstrap]);

        return $template;
    }

    private static function aurelia(): KunenaTemplateAurelia
    {
        $template = new class () extends KunenaTemplateAurelia {
            public function __construct()
            {
            }

            public function addScript(string $filename, $options = [], $attribs = []): never
            {
                throw new RuntimeException($filename);
            }
        };
        $template->name   = 'aurelia';
        $template->params = new Registry(['bootstrap' => '1']);

        return $template;
    }

    public function testAgoraLoadsOnlyTheScriptsOnCassiopeia(): void
    {
        $this->assertSame(self::SCRIPTS, $this->loaded(self::agora(), 'cassiopeia', ''));
        $this->assertSame(self::SCRIPTS, $this->loaded(self::agora(), 'cassiopeia_mine', 'cassiopeia'));
    }

    public function testAgoraLoadsTheStyleSheetOnAnotherTemplate(): void
    {
        $this->assertSame(['loadCss', ...self::SCRIPTS], $this->loaded(self::agora(), 'helix', ''));
    }

    public function testAgoraLoadsNothingOfBootstrapWithoutTheOption(): void
    {
        $this->assertSame([], $this->loaded(self::agora('0'), 'helix', ''));
    }

    public function testAureliaKeepsTheStyleSheetOnCassiopeia(): void
    {
        $this->assertSame(['loadCss', ...self::SCRIPTS], $this->loaded(self::aurelia(), 'cassiopeia', ''));
        $this->assertSame(['loadCss', ...self::SCRIPTS], $this->loaded(self::aurelia(), 'cassiopeia_mine', 'cassiopeia'));
    }

    /**
     * The variables which the build of Bootstrap of Cassiopeia reads, and the filled buttons in the colours of Agora (the one which
     * warns a user was the yellow of Bootstrap): a selector and the declarations it has.
     *
     * @return array<string,array{string,string[]}>
     */
    public static function variables(): array
    {
        $agora = '#kunena.layout.agora';

        return [
            'the tooltips'               => [$agora . ' .tooltip', ['--tooltip-max-width:var(--bs-tooltip-max-width)', '--tooltip-opacity:var(--bs-tooltip-opacity)', '--tooltip-font-size:var(--bs-tooltip-font-size)']],
            'the buttons'                => [$agora . ' .btn', ['--btn-font-weight:550', '--btn-focus-box-shadow:0 0 0 0.2rem var(--bs-focus-ring-color)']],
            'the small buttons'          => [$agora . ' .btn-sm', ['--btn-font-size:0.85rem']],
            'the bars of a poll'         => [$agora . ' .progress', ['--progress-bg:var(--agora-surface-hover)', '--progress-bar-bg:var(--agora-text-muted)']],
            'the breadcrumbs'            => [$agora . ' .breadcrumb', ['--breadcrumb-item-active-color:var(--agora-text-muted)']],
            'the button of the menu'     => [$agora . ' .agora-navbar', ['--navbar-toggler-focus-width:0.2rem']],
            'the button of a warning'    => [$agora . ' .btn-warning', ['--agora-btn-fill:var(--agora-warning)', '--bs-btn-bg:var(--agora-btn-fill)', '--bs-btn-hover-bg:var(--agora-btn-strong)']],
            'the button of a done file'  => [$agora . ' .btn-success', ['--agora-btn-fill:var(--agora-success-fill)', '--agora-btn-text:var(--agora-on-success)', '--bs-btn-disabled-bg:var(--agora-btn-fill)']],
            'a dark switch which is off' => [$agora . '[data-bs-theme=dark] .form-switch .form-check-input:not(:checked):not(:focus)', ['--form-switch-bg:url(']],
        ];
    }

    /**
     * @param   string[]  $declarations  the declarations
     */
    #[DataProvider('variables')]
    public function testAgoraSetsTheVariables(string $selector, array $declarations): void
    {
        $rules = '';

        foreach (self::rules() as [$selectors, $body]) {
            if (\in_array($selector, $selectors, true)) {
                $rules .= $body . ';';
            }
        }

        foreach ($declarations as $declaration) {
            $this->assertStringContainsString(';' . $declaration, ';' . $rules);
        }
    }

    /**
     * The rules of the compiled style sheet of Agora: the selectors and the declarations of each one.
     *
     * @return array<int,array{string[],string}>
     */
    private static function rules(): array
    {
        static $rules = [];

        if ($rules) {
            return $rules;
        }

        $root = \dirname(__DIR__, 6);

        if (!class_exists(Compiler::class)) {
            require_once $root . '/src/libraries/kunena/External/autoload.php';
        }

        $file = $root . '/src/site/template/agora/assets/scss/agora.scss';
        $scss = new Compiler();
        $scss->addImportPath(\dirname($file));
        $css = preg_replace('~/\*.*?\*/~s', '', $scss->compileString((string) file_get_contents($file), $file)->getCss());

        preg_match_all('~([^{};]+)\{([^{}]*)\}~', $css, $matches, PREG_SET_ORDER);

        foreach ($matches as [, $selectors, $body]) {
            $rules[] = [
                array_map(static fn ($selector): string => str_replace('"', '', trim($selector)), explode(',', $selectors)),
                preg_replace(['~\s*;\s*~', '~^\s+|\s+$~', '~(^|;)([\w-]+):\s+~'], [';', '', '$1$2:'], $body),
            ];
        }

        return $rules;
    }
}
