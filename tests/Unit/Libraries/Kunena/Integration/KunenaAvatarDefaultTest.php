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

namespace Kunena\Tests\Unit\Libraries\Kunena\Integration;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Plugin\Kunena\Kunena\Helper\KunenaAvatarKunena;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A user without a picture: a person on a tint of a colour of their own, in place of the two pictures of before (the picture
 * "no photo" and the thin person icon, which looked like two kinds of missing pictures).
 */
final class KunenaAvatarDefaultTest extends UnitTestCase
{
    public function testAGuestHasNoHue(): void
    {
        $this->assertNull(KunenaAvatar::hue(0));
        $this->assertNull(KunenaAvatar::hue(-1));
    }

    /**
     * A user keeps their colour, and users with ids next to each other get colours far apart (the golden angle).
     */
    public function testNeighbouringUsersGetHuesFarApart(): void
    {
        $this->assertSame(KunenaAvatar::hue(47), KunenaAvatar::hue(47));

        for ($id = 1; $id < 200; $id++) {
            $a = KunenaAvatar::hue($id);
            $b = KunenaAvatar::hue($id + 1);

            $this->assertGreaterThanOrEqual(0, $a);
            $this->assertLessThan(360, $a);

            $distance = abs($a - $b);
            $this->assertGreaterThanOrEqual(90, min($distance, 360 - $distance), "users {$id} and " . ($id + 1));
        }
    }

    public static function defaults(): array
    {
        return [
            'the picture of Kunena' => ['nophoto.png', true],
            'written otherwise'     => [' NoPhoto.png ', true],
            'none'                  => ['', true],
            'a picture of the site' => ['mysite.png', false],
        ];
    }

    /**
     * A site which chose a default picture of its own keeps it.
     */
    #[DataProvider('defaults')]
    public function testOnlyTheDefaultPictureOfKunenaIsReplaced(string $default, bool $replaced): void
    {
        require_once Files::path('src/plugins/plg_kunena_kunena/src/Helper/KunenaAvatarKunena.php');

        $this->assertSame($replaced, KunenaAvatarKunena::isStockDefault($default));
    }

    /**
     * The values which the test of the link replaces, put back after the test.
     */
    private array $saved = [];

    protected function tearDown(): void
    {
        if (!$this->saved) {
            return;
        }

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, $this->saved['templates']);
        Factory::$application = $this->saved['application'];
        Factory::$language    = $this->saved['language'];
    }

    /**
     * The avatar of a user of an integration which has no picture for them, at the size "thumb" (36 x 48) of the template, or
     * the address $url of their picture when $default is false.
     */
    private function link(int $userid, string $name, string $class, $sizex, int $sizey = 90, string $online = '', bool $default = true): string
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(
            static fn ($string) => $string === 'COM_KUNENA_LIB_AVATAR_TITLE' ? "%s's Avatar" : $string,
        );

        $this->saved = [
            'config'      => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
            'templates'   => (new ReflectionProperty(KunenaTemplate::class, '_instances'))->getValue(),
            'application' => Factory::$application,
            'language'    => Factory::$language,
        ];

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['template' => 'aurelia']]));

        $site = $this->createStub(CMSApplicationInterface::class);
        $site->method('isClient')->willReturn(false);
        $site->method('getInput')->willReturn(new Input([]));
        Factory::$application = $site;
        Factory::$language    = $language;

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['topicicontype' => 'image', 'avatarSizeXThumb' => 36, 'avatarSizeYThumb' => 48]);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);

        $user         = $this->createStub(KunenaUser::class);
        $user->userid = $userid;
        $user->method('getName')->willReturn($name);

        $avatar = new class ($default) extends KunenaAvatar {
            public function __construct(private readonly bool $default)
            {
            }

            protected function usesDefault(KunenaUser $user): bool
            {
                return $this->default;
            }

            protected function _getURL(KunenaUser $user, int $sizex, int $sizey): string
            {
                return 'https://example.com/media/kunena/avatars/users/avatar' . $user->userid . '.jpg';
            }
        };

        return $avatar->getLink($user, $class, $sizex, $sizey, $online);
    }

    public function testThePersonInTheColourOfTheUser(): void
    {
        $hue = KunenaAvatar::hue(47);

        $this->assertSame(
            '<span class="rounded kavatar kavatar-default" style="--kavatar-hue:' . $hue . ';width:36px;height:48px" data-bs-toggle="tooltip"'
                . ' title="Demo Person1&#039;s Avatar" role="img" aria-label="Demo Person1&#039;s Avatar"><span>' . KunenaAvatar::DEFAULT_SVG . '</span></span>',
            $this->link(47, 'Demo Person1', 'rounded', 'thumb'),
        );
    }

    /**
     * The person is not a child of the avatar itself: the templates size an svg there (the old person icon) to the half of it.
     */
    public function testThePersonIsInABoxOfItsOwn(): void
    {
        $html = $this->link(47, 'Demo Person1', 'kavatar', 44, 44);

        $this->assertStringContainsString('aria-label="Demo Person1&#039;s Avatar"><span><svg ', $html);
        $this->assertStringContainsString('aria-hidden="true"', KunenaAvatar::DEFAULT_SVG);
        $this->assertStringContainsString('fill="currentColor"', KunenaAvatar::DEFAULT_SVG);
    }

    public function testAGuestIsGrey(): void
    {
        $this->assertStringStartsWith(
            '<span class="kavatar kavatar-default kavatar-default-guest" style="--kavatar-hue:0;width:90px;height:90px"',
            $this->link(0, 'Anonymous', 'kavatar', 90, 90),
        );
    }

    public function testTheStatusIsAClass(): void
    {
        $this->assertStringStartsWith(
            '<span class="rounded-circle green kavatar kavatar-default status-green"',
            $this->link(5, 'Jane Doe', 'rounded-circle green', 20, 20, 'green'),
        );
    }

    public function testTheNameIsEscaped(): void
    {
        $html = $this->link(5, '<b>"x" y</b>', 'none', 90, 90);

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('title="&lt;b&gt;&quot;x&quot; y&lt;/b&gt;&#039;s Avatar"', $html);
        $this->assertStringStartsWith('<span class="kavatar kavatar-default"', $html);
    }

    /**
     * A user with a picture of their own keeps it.
     */
    public function testAPictureOfTheUserIsKept(): void
    {
        $html = $this->link(47, 'Demo Person1', 'kavatar', 20, 20, '', false);

        $this->assertStringStartsWith('<img loading=lazy class="kavatar" src="https://example.com/media/kunena/avatars/users/avatar47.jpg"', $html);
        $this->assertStringNotContainsString('kavatar-default', $html);
    }

    /**
     * The style goes to the document each time: a cached part of the page ("Who is online") is made with an empty document, and kept no style
     * when an avatar before it had added it.
     */
    public function testTheStyleOfTheDefaultAvatarIsInEveryDocument(): void
    {
        $this->link(5, 'Jane', 'kavatar', 'thumb');

        $avatar = new class () extends KunenaAvatar {
        };
        $user         = $this->createStub(KunenaUser::class);
        $user->userid = 5;
        $user->method('getName')->willReturn('Jane');

        foreach (['the page', 'the part which is cached'] as $part) {
            $styles = 0;
            $assets = $this->createStub(WebAssetManager::class);
            $assets->method('__call')->willReturnCallback(static function (string $method) use (&$styles, $assets): Stub {
                $styles += (int) ($method === 'addInlineStyle');

                return $assets;
            });
            $document = $this->createStub(HtmlDocument::class);
            $document->method('getWebAssetManager')->willReturn($assets);
            $site = $this->createStub(CMSApplication::class);
            $site->method('getDocument')->willReturn($document);
            Factory::$application = $site;

            (new ReflectionMethod(KunenaAvatar::class, 'getDefault'))->invoke($avatar, $user, 'kavatar', (object) ['x' => 36, 'y' => 48, 'width' => 36, 'height' => 48], '');

            $this->assertSame(1, $styles, $part);
        }
    }
}
