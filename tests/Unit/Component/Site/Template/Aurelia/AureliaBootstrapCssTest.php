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

use Joomla\CMS\Factory;
use Kunena\Tests\Unit\UnitTestCase;
use KunenaTemplateAgora;
use KunenaTemplateAurelia;
use ReflectionMethod;

/**
 * With Agora on Cassiopeia (or a child of it), which has Bootstrap in its own style sheet, the style sheet of Bootstrap of Joomla is
 * not loaded a second time: the forum loaded 227 KB more on every page. Aurelia keeps it, because Cassiopeia's build names its
 * variables without the prefix bs- and Aurelia reads the --bs-* variables; Agora sets every one of them which it reads.
 */
final class AureliaBootstrapCssTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        if (!\defined('KPATH_SITE')) {
            \define('KPATH_SITE', \dirname(__DIR__, 6) . '/src/site');
        }

        $this->application = Factory::$application;

        require_once \dirname(__DIR__, 6) . '/src/site/template/agora/template.php';
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;

        parent::tearDown();
    }

    public function testCassiopeiaAndItsChildrenHaveBootstrap(): void
    {
        $this->assertTrue(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'cassiopeia', 'parent' => '']));
        $this->assertTrue(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'cassiopeia_mine', 'parent' => 'cassiopeia']));
    }

    public function testAnotherTemplateGetsTheStyleSheetOfJoomla(): void
    {
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'helix', 'parent' => '']));
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'mine']));
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap(null));
    }

    public function testAureliaKeepsTheStyleSheetOfJoomlaOnCassiopeia(): void
    {
        $this->siteTemplate('cassiopeia');

        $this->assertFalse($this->leavesOutBootstrap(KunenaTemplateAurelia::class));
    }

    public function testAgoraLeavesItOutOnCassiopeiaOnly(): void
    {
        $this->siteTemplate('cassiopeia');
        $this->assertTrue($this->leavesOutBootstrap(KunenaTemplateAgora::class));

        $this->siteTemplate('helix');
        $this->assertFalse($this->leavesOutBootstrap(KunenaTemplateAgora::class));
    }

    /**
     * Every --bs-* variable which the style sheet of Agora (its SCSS and the SCSS of Aurelia which it imports) reads without a
     * fallback is set by it: without the style sheet of Joomla, an unset variable takes the whole property away (a border, a
     * background, the colours of a button).
     */
    public function testAgoraSetsEveryVariableOfBootstrapWhichItReads(): void
    {
        $root    = \dirname(__DIR__, 6) . '/src/site/template';
        $sources = glob($root . '/agora/assets/scss/{,*/}*.scss', GLOB_BRACE);

        preg_match_all('#@import\s+"\.\./\.\./\.\./aurelia/assets/scss/([a-z_-]+)";#', file_get_contents($root . '/agora/assets/scss/agora.scss'), $imports);

        foreach ($imports[1] as $name) {
            $sources[] = $root . "/aurelia/assets/scss/{$name}.scss";
        }

        $this->assertNotEmpty($imports[1]);

        $read = [];
        $set  = [];

        foreach ($sources as $file) {
            $scss = file_get_contents($file);

            preg_match_all('#var\((--bs-[a-z0-9-]+)\)#', $scss, $matches);
            $read = array_merge($read, $matches[1]);

            preg_match_all('#(--bs-[a-z0-9-]+)\s*:#', $scss, $matches);
            $set = array_merge($set, $matches[1]);
        }

        $this->assertContains('--bs-primary', $read);
        $this->assertSame([], array_values(array_diff(array_unique($read), $set)));
    }

    private function siteTemplate(string $name): void
    {
        // SiteApplication is final: an application with only the site template.
        Factory::$application = new readonly class ($name) {
            public function __construct(private string $name)
            {
            }

            public function getTemplate(bool $params = false): object
            {
                return (object) ['template' => $this->name, 'parent' => ''];
            }
        };
    }

    /**
     * @param   class-string  $class  The class of the template.
     */
    private function leavesOutBootstrap(string $class): bool
    {
        return (new ReflectionMethod($class, 'bootstrapOfSiteTemplateIsEnough'))->invoke(self::bare($class));
    }
}
