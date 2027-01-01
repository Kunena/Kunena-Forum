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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Kunena > Plugins: Publish and Unpublish report what was done. The model of the plugins of Joomla gives false without an exception
 * (a manager of Kunena without the right to change the state of the plugins, a table error), and the page said "1 plugin
 * unpublished" while the plugin stayed published; it also counted the plugins of the missing extensions, which are left out. (The
 * task needs a whole site: its code is read.)
 */
final class PluginsPublishFailureTest extends UnitTestCase
{
    public function testAFailedPublishIsAnError(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/PluginsController.php'));

        $this->assertSame(1, preg_match('/public function publish\(\).*?\n    \}\n/s', $source, $method));
        // The model of Kunena throws the refusal of the model of Joomla (getError() is deprecated).
        $this->assertMatchesRegularExpression("/\\\$model->publish\\(\\\$cids_exist, \\\$value\\);\n\s*\\} catch \\(KunenaException \\\$e\\) \\{\n\s*\\\$this->setMessage\\(\\\$e->getMessage\\(\\), 'error'\\);/", $method[0]);
        $this->assertMatchesRegularExpression("/\\} catch \\(Exception \\\$e\\) \\{\n.*\n\s*\\\$this->setMessage\\(Text::_\\('JERROR_AN_ERROR_HAS_OCCURRED'\\), 'error'\\);/", $method[0]);
        $this->assertStringContainsString('Text::plural($ntext, \count($cids_exist))', $method[0]);
    }

    /**
     * A click on the name of a plugin did nothing on a site without the guided tours of Joomla, whose module loads the script of the dialogs.
     */
    public function testTheListLoadsTheScriptOfItsDialogs(): void
    {
        $code = Files::read('src/admin/tmpl/plugins/default.php');

        $this->assertStringContainsString('data-joomla-dialog', $code);
        $this->assertStringContainsString("->useScript('joomla.dialog-autocreate')", $code);
    }

    /**
     * The plugin of an extension which was uninstalled could not be disabled: the page said that it cannot be enabled.
     */
    public function testAPluginWithoutItsExtensionCanBeDisabled(): void
    {
        $code  = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/PluginsController.php'));
        $loop  = substr($code, (int) strpos($code, 'foreach ($plg_kunena_exts as $plg) {'));
        $first = (int) strpos($loop, 'if ($value !== 1) {');

        $this->assertGreaterThan(0, $first);
        $this->assertLessThan(strpos($loop, 'file_exists('), $first);
        $this->assertStringStartsWith("if (\$value !== 1) {\n                \$cids_exist[] = \$plg->extension_id;\n            } elseif (", substr($loop, $first));
    }
}
