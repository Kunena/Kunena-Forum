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

namespace Kunena\Tests\Unit\Component\Site\Controllers;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\DI\Container;
use Joomla\DI\Exception\KeyNotFoundException;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The signature of a new user who may not post links and images goes through patterns whose time grows with the square of the length:
 * only a text of a bounded length does, as a request can send any length and the maximum of the option was applied after them.
 */
final class UserControllerSignatureLengthTest extends UnitTestCase
{
    private const int USERID = 987654;

    private mixed $language;

    private mixed $container;

    private mixed $users;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->loadUserHelper();

        $this->language  = Factory::$language;
        $this->container = Factory::$container;
        $this->users     = (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->getValue();

        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);

        // No service at all: the save of the profile stops after the signature, where the socials ask for the cache.
        Factory::$container = new Container();
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$language  = $this->language;
            Factory::$container = $this->container;
            (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->setValue(null, $this->users);
        }

        parent::tearDown();
    }

    /**
     * Loading KunenaUserHelper loads the user of the request: give it a guest, an empty configuration and the avatars of Kunena,
     * and take them back afterwards.
     */
    private function loadUserHelper(): void
    {
        if (class_exists(KunenaUserHelper::class, false)) {
            return;
        }

        $avatars     = new ReflectionProperty(KunenaAvatar::class, 'instance');
        $oldAvatars  = $avatars->getValue();
        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $oldConfig   = $config->getValue();
        $application = Factory::$application;
        $guest       = $this->createStub(CMSApplicationInterface::class);
        $guest->method('getDispatcher')->willReturn(new Dispatcher());

        $avatars->setValue(null, new KunenaAvatar());
        $config->setValue(null, self::bare(KunenaConfig::class, ['config' => []]));
        Factory::$application = $guest;

        try {
            class_exists(KunenaUserHelper::class);
        } finally {
            $avatars->setValue(null, $oldAvatars);
            $config->setValue(null, $oldConfig);
            Factory::$application = $application;
        }
    }

    /**
     * The signature which saveProfile() gives to the user.
     */
    private function save(string $signature, int $maxSig, bool $linksAllowed = false, string $stored = ''): string
    {
        $user            = $this->createStub(KunenaUser::class);
        $user->userid    = self::USERID;
        $user->signature = $stored;
        $user->method('checkUserAllowedLinksImages')->willReturn($linksAllowed);
        (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->setValue(null, [self::USERID => $user]);

        $input = new class (['signature' => $signature]) extends Input {
            public function __construct(array $post)
            {
                parent::__construct([]);

                $this->inputs['POST'] = new Input($post);
            }

            public function getMethod()
            {
                return 'POST';
            }
        };

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn($input);

        $controller = self::bare(UserController::class, [
            'app'    => $app,
            'config' => (object) ['signature' => 1, 'maxSig' => $maxSig],
            'me'     => $user,
            'user'   => (object) ['id' => self::USERID],
        ]);

        try {
            self::invoke($controller, 'saveProfile');
            $this->fail('The save goes on after the signature without a site.');
        } catch (KeyNotFoundException) {
            return $user->signature;
        }
    }

    public static function longSignatures(): array
    {
        return [
            'links which are not closed'            => [str_repeat('[url]', 60000)],
            'link tags which are not closed'        => [str_repeat('[url ', 60000)],
            'links with a value, not closed'        => [str_repeat('[url=', 1000) . str_repeat(']', 300000)],
            'images with a value, not closed'       => [str_repeat('[img=', 1000) . str_repeat(']', 300000)],
            'one run of letters without an address' => [str_repeat('a', 300000) . ' .'],
        ];
    }

    #[DataProvider('longSignatures')]
    public function testOnlyABoundedPartOfALongSignatureGoesThroughThePatterns(string $signature): void
    {
        $start = hrtime(true);

        // Nothing in these texts is a link, so what is left is the part which went through the patterns.
        $this->assertSame(substr($signature, 0, 9999), $this->save($signature, 0), 'without a maximum');
        $this->assertSame(substr($signature, 0, 300), $this->save($signature, 300), 'with the default maximum');

        $this->assertLessThan(5, (hrtime(true) - $start) / 1e9, 'The seconds of two saves (less than half a second, also without the JIT of PCRE).');
    }

    public static function signatures(): array
    {
        return [
            'no link'                                   => ['Greetings from me. Bye', 'Greetings from me. Bye'],
            'a link with a value'                       => ['a [url=http://93.184.216.34/x]b[/url] c', 'a  c'],
            'an image without a value'                  => ['a [img]http://93.184.216.34/x[/img] c', 'a  c'],
            'a link which is there after the first one' => ['a [ur[img]x[/img]l=93.184.216.34]b[/url] c', 'a  c'],
            'an image which is there after the first'   => ['a [im[url]x[/url]g=93.184.216.34]b[/img] c', 'a  c'],
            'an address without a scheme'               => ['see (www.example.com/a?b=c) now', 'see () now'],
            'an address after other letters'            => ['пример.example.com', 'пример'],
            'two addresses'                             => ['(example.com)(example.org)', '()()'],
            'an address with a scheme, made by the cut' => ['x(ht[ur[img]x[/img]l=a]b[/url]tp://example.com)', 'x()'],
        ];
    }

    #[DataProvider('signatures')]
    public function testTheLinksAreTakenOutOfTheSignature(string $signature, string $expected): void
    {
        $this->assertSame($expected, $this->save($signature, 300));
    }

    /**
     * The links are taken out before the maximum of the option is applied: the text after a long link stays.
     */
    public function testTheMaximumOfTheOptionCountsTheTextWithoutTheLinks(): void
    {
        $this->assertSame('Hello  world', $this->save('Hello [url=http://93.184.216.34/' . str_repeat('x', 300) . ']a[/url] world', 20));
    }

    /**
     * No pattern, no other maximum than the one of the option: a user who may post links, and a signature which is not changed.
     */
    public function testASignatureWhichKeepsItsLinksHasOnlyTheMaximumOfTheOption(): void
    {
        $signature = str_repeat('[url]http://93.184.216.34/[/url] ', 400);

        $this->assertSame($signature, $this->save($signature, 0, true));
        $this->assertSame(substr($signature, 0, 300), $this->save($signature, 300, true));
        $this->assertSame($signature, $this->save($signature, 0, false, $signature));
    }
}
