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

namespace Kunena\Tests\Unit\Support;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use ReflectionProperty;

/**
 * For the tests of tryAuthorise() with a user whose id is null (issue #10610): he gets the answer of a guest, under the key 0 of
 * the caches. PHP 8.4 makes the key '' of null without a word, newer versions report a deprecation: the tests look at the keys.
 */
trait AuthoriseWithoutIdTrait
{
    private const int CATEGORY = 5;

    /**
     * The objects which the stand-ins replace, put back after the test.
     */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // A category which allows everything, an access without moderators, a forum where guests do not write and a language which
        // gives back the keys.
        $category = $this->createStub(KunenaCategory::class);
        $category->method('exists')->willReturn(true);
        $category->method('tryAuthorise')->willReturn(null);
        $category->params = new Registry();
        $language         = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        $this->saved = [
            'categories' => KunenaCategoryHelper::$_instances,
            'access'     => $this->replace(KunenaAccess::class, self::bare(KunenaAccess::class)),
            'config'     => $this->replace(KunenaConfig::class, self::bare(KunenaConfig::class, ['config' => ['pubWrite' => '0']])),
            'language'   => Factory::$language,
        ];

        KunenaCategoryHelper::$_instances = [self::CATEGORY => $category];
        Factory::$language                = $language;
    }

    protected function tearDown(): void
    {
        if (!$this->saved) {
            return;
        }

        KunenaCategoryHelper::$_instances = $this->saved['categories'];
        $this->replace(KunenaAccess::class, $this->saved['access']);
        $this->replace(KunenaConfig::class, $this->saved['config']);
        Factory::$language = $this->saved['language'];
    }

    /**
     * Set the instance of a class with a static $instance and give back the one it had.
     */
    private function replace(string $class, mixed $instance): mixed
    {
        $property = new ReflectionProperty($class, 'instance');
        $old      = $property->getValue();
        $property->setValue(null, $instance);

        return $old;
    }

    private static function visitor(?int $userid): KunenaUser
    {
        return self::bare(KunenaUser::class, ['userid' => $userid, '_exists' => false, 'banned' => null, 'blocked' => 0]);
    }

    /**
     * The user without an id and the guest get the same answer, each from an object of his own, and the caches have the key 0 only.
     *
     * @param   callable     $create  Makes a new object with tryAuthorise().
     * @param   string       $action  The action.
     * @param   string|null  $error   The message of the refusal, null when the action is allowed.
     * @param   int          $code    The code of the refusal.
     * @param   string[]     $caches  The caches which the action fills.
     */
    private function assertAnswerOfAGuest(callable $create, string $action, ?string $error, int $code, array $caches): void
    {
        foreach (['no id' => null, 'guest' => 0] as $name => $userid) {
            $object = $create();
            $user   = self::visitor($userid);
            $answer = $object->tryAuthorise($action, $user, false);

            if ($error === null) {
                $this->assertNull($answer, $name);
            } else {
                $this->assertInstanceOf(KunenaExceptionAuthorise::class, $answer, $name);
                $this->assertSame([$error, $code], [$answer->getMessage(), $answer->getCode()], $name);
            }

            foreach ($caches as $cache) {
                $this->assertSame([0], array_keys((new ReflectionProperty($object, $cache))->getValue($object)), "$name: $cache");
            }

            $this->assertSame($userid, $user->userid, $name);
        }
    }
}
