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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use KunenaScssPhp\ScssPhp\Compiler;
use ReflectionProperty;

/**
 * An SCSS source which does not compile (an error typed in the editor of the template in the backend) keeps the style sheet which
 * was compiled before, and the error is kept for the backend: the exception of the compiler went up to the page, so every page
 * of the forum was an error until somebody fixed the file.
 */
final class KunenaTemplateScssErrorTest extends UnitTestCase
{
    private string $name = '';

    private string $source = '';

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The compiler of the forum is in its own autoloader (its namespace is prefixed).
        if (!class_exists(Compiler::class)) {
            require_once \dirname(__DIR__, 5) . '/src/libraries/kunena/External/autoload.php';
        }

        if (!\defined('KPATH_MEDIA')) {
            \define('KPATH_MEDIA', JPATH_ROOT . '/media/kunena');
        }

        $this->name   = 'kdscsstest' . bin2hex(random_bytes(4));
        $this->source = JPATH_ROOT . '/tmp/' . $this->name . '.scss';
    }

    protected function tearDown(): void
    {
        $folder = KPATH_MEDIA . '/cache/' . $this->name;

        foreach ([$folder . '/css/out.css', $this->source] as $file) {
            if ($this->name !== '' && is_file($file)) {
                unlink($file);
            }
        }

        foreach ([$folder . '/css', $folder] as $dir) {
            if ($this->name !== '' && is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    private function template(): KunenaTemplate
    {
        $template = $this->bare(KunenaTemplate::class);
        (new ReflectionProperty(KunenaTemplate::class, 'name'))->setValue($template, $this->name);

        return $template;
    }

    public function testASourceWhichDoesNotCompileKeepsTheStyleSheet(): void
    {
        $output = KPATH_MEDIA . '/cache/' . $this->name . '/css/out.css';
        mkdir(\dirname($output), 0755, true);
        file_put_contents($output, 'a{color:red}');
        touch($output, time() - 100);

        file_put_contents($this->source, 'a { color: blue;');

        $template = $this->template();
        $template->compileScss($this->source, 'out.css');

        $this->assertSame('a{color:red}', file_get_contents($output));
        $this->assertNotSame('', $template->getScssError());

        clearstatcache();
        $this->assertGreaterThanOrEqual(filemtime($this->source), filemtime($output), 'Not compiled again at the next page.');
    }

    public function testASourceWhichCompilesIsCompiled(): void
    {
        file_put_contents($this->source, 'a { color: blue; }');

        $template = $this->template();
        $template->compileScss($this->source, 'out.css');

        $this->assertSame('a{color:blue}', trim((string) file_get_contents(KPATH_MEDIA . '/cache/' . $this->name . '/css/out.css')));
        $this->assertSame('', $template->getScssError());
    }
}
