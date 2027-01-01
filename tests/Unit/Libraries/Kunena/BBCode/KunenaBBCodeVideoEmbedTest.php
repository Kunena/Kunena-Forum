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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * [video] embedded most providers as a Flash player (<object> with <param> and <embed>), which no browser plays any more: the post
 * showed an empty box instead of the video. A provider is embedded in a frame of its player now, any other gives its address as a
 * link.
 */
final class KunenaBBCodeVideoEmbedTest extends UnitTestCase
{
    private const string BBCODE = 'src/libraries/kunena/src/BBCode/KunenaBBCode.php';

    protected function setUp(): void
    {
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path(self::BBCODE);
        }
    }

    public function testEveryProviderIsAFrameOfItsPlayer(): void
    {
        $providers = KunenaBBCodeLibrary::videoProviders();

        $this->assertNotEmpty($providers);

        foreach ($providers as $type => $provider) {
            $this->assertCount(4, $provider, $type);
            [$width, $height, $player] = $provider;

            $this->assertGreaterThan(0, $width, $type);
            $this->assertGreaterThan(0, $height, $type);
            $this->assertStringStartsWith('https://', $player, $type);
            $this->assertStringContainsString('%vcode%', $player, $type);
            $this->assertStringNotContainsString('.swf', $player, $type);
        }
    }

    public function testTheTagWritesNoPluginObject(): void
    {
        $source = Files::read(self::BBCODE);

        foreach (['<object', '<param', '<embed', 'shockwave', 'clsid:'] as $plugin) {
            $this->assertStringNotContainsStringIgnoringCase($plugin, $source, $plugin);
        }
    }

    public function testADailymotionAddressIsEmbedded(): void
    {
        [, , $player, $match] = KunenaBBCodeLibrary::videoProviders()['dailymotion'];

        $this->assertSame('https://www.dailymotion.com/embed/video/%vcode%', $player);

        // The address of a video today, and the older one with the title after the code.
        foreach (['https://www.dailymotion.com/video/x8abc12', 'https://www.dailymotion.com/video/x8abc12_a-title_news'] as $address) {
            $this->assertSame(1, preg_match("/$match/i", $address, $regs), $address);
            $this->assertSame('x8abc12', $regs[1], $address);
        }
    }

    public function testAFlashOnlyProviderIsALink(): void
    {
        $providers = KunenaBBCodeLibrary::videoProviders();

        foreach (['bofunk', 'break', 'clipfish', 'metacafe', 'rutube', 'sapo', 'veoh', 'videojug', 'youku'] as $type) {
            $this->assertArrayNotHasKey($type, $providers, $type);
        }
    }
}
