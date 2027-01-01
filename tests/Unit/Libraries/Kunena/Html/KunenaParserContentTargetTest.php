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

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Plugin\PluginHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * "Run plugins on" of the system plugin of Kunena: every choice does something. "Bodies" and "section_headerdesc" were read nowhere.
 */
final class KunenaParserContentTargetTest extends UnitTestCase
{
    private mixed $plugins = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->plugins = (new ReflectionProperty(PluginHelper::class, 'plugins'))->getValue();
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $this->plugins);

        parent::tearDown();
    }

    public static function choices(): array
    {
        return [
            'bodies are the posts'                  => ['body', 'message', true],
            'messages'                              => ['message', 'message', true],
            'the header of a section'               => ['section_headerdesc', 'section_headerdesc', true],
            'a section, as before'                  => ['category_headerdesc', 'section_headerdesc', true],
            'a category is no section'              => ['section_headerdesc', 'category_headerdesc', false],
            'the titles are not the posts'          => ['title', 'message', false],
        ];
    }

    #[DataProvider('choices')]
    public function testTheChoiceDoesWhatItSays(string $chosen, string $target, bool $runs): void
    {
        $plugin = (object) ['type' => 'system', 'name' => 'kunena', 'params' => json_encode(['jcontentevents' => 1, 'jcontentevent_target' => [$chosen]]), 'id' => 1];
        (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, [$plugin]);

        $this->assertSame($runs, KunenaParser::isContentTarget($target));
    }

    public function testASectionHasItsOwnTarget(): void
    {
        $this->assertStringContainsString("\$this->isSection() ? 'section_headerdesc' : 'category_headerdesc'", Files::read('src/libraries/kunena/src/Forum/Category/KunenaCategory.php'));
    }
}
