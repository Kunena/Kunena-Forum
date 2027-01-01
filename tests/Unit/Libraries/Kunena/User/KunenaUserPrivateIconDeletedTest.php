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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * No button to write a private message to the author of a post who is not a user any more (deleted in Joomla): the posts keep
 * his id, the profile box of the post showed the button, and it opened the form of a message to nobody (uddeIM, the inbox).
 */
final class KunenaUserPrivateIconDeletedTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        // The private messages of the site give a button for any id.
        $private = $this->createStub(KunenaPrivate::class);
        $private->method('showIcon')->willReturn('<a href="/write">PM</a>');

        $this->saved = [
            'language' => Factory::$language,
            'private'  => (new ReflectionProperty(KunenaPrivate::class, 'instance'))->getValue(),
        ];

        Factory::$language = $language;
        (new ReflectionProperty(KunenaPrivate::class, 'instance'))->setValue(null, $private);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$language = $this->saved['language'];
            (new ReflectionProperty(KunenaPrivate::class, 'instance'))->setValue(null, $this->saved['private']);
        }

        parent::tearDown();
    }

    public function testNoButtonForAUserWhoIsGone(): void
    {
        $this->assertEmpty($this->user(false)->profileIcon('private'), 'The author is deleted.');
        $this->assertStringContainsString('href="/write"', $this->user(true)->profileIcon('private'), 'The author is a user.');
    }

    private function user(bool $exists): KunenaUser
    {
        $user         = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        $user->userid = 1234;
        $user->exists($exists);

        return $user;
    }
}
