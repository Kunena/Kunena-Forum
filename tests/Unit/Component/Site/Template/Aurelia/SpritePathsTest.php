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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpritePathsTest extends TestCase
{
    public static function sprites(): array
    {
        return [
            'profile'  => ['profile.scss', 'kicon-profile', 'iconsets/profile/default/default.png'],
            'verified' => ['twitter.scss', 'verified', 'images/sprite.png'],
        ];
    }

    #[DataProvider('sprites')]
    public function testSpritePathIsRelativeToCompiledCss(string $file, string $selector, string $sprite): void
    {
        $root   = dirname(__DIR__, 6);
        $source = file_get_contents($root . '/src/site/template/aurelia/assets/scss/' . $file);

        $this->assertIsString($source);
        $this->assertMatchesRegularExpression(
            '/\.' . preg_quote($selector, '/') . '\b[^{]*\{[^}]*url\(["\']\.\.\/\.\.\/\.\.\/core\/'
                . preg_quote($sprite, '/') . '["\']\)/s',
            $source
        );
        $this->assertFileExists($root . '/src/media/kunena/core/' . $sprite);
    }
}
