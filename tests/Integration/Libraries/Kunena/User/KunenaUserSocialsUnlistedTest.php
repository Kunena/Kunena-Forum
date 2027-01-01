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

namespace Kunena\Tests\Integration\Libraries\Kunena\User;

use ArrayIterator;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * The page Socials says that the values of the users stay when a website is removed from the list: the next save of the profile of a user
 * wrote only the websites of the list, and the value was gone when the website came back.
 */
final class KunenaUserSocialsUnlistedTest extends LibraryTestCase
{
    private const int USER = 10;

    private mixed $components = null;

    protected function setUp(): void
    {
        parent::setUp();

        Factory::getContainer()->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $this->components = (new ReflectionProperty(ComponentHelper::class, 'components'))->getValue();
        $this->insertRow('#__kunena_users', ['userid' => self::USER, 'socials' => '{"facebook":{"value":"fbuser"},"github":{"value":"ghuser"}}']);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, $this->components);
        (new ReflectionProperty(KunenaUserSocials::class, 'providers'))->setValue(null, null);

        parent::tearDown();
    }

    /**
     * The socials of the user, with these websites in the list of the admin.
     */
    private function socials(string ...$keys): KunenaUserSocials
    {
        $record = new ComponentRecord(['option' => 'com_kunena', 'enabled' => 1]);
        $record->setParams(new Registry(['socials' => array_map(
            static fn (string $key): array => ['key' => $key, 'title' => $key, 'url' => '##VALUE##', 'fa' => '', 'nourl' => 1, 'enabled' => 1],
            $keys,
        )]));
        (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, ['com_kunena' => $record] + (array) $this->components);
        (new ReflectionProperty(KunenaUserSocials::class, 'providers'))->setValue(null, null);

        return KunenaUserSocials::getInstance(self::USER, false);
    }

    public function testTheValueOfARemovedWebsiteIsKept(): void
    {
        $socials = $this->socials('facebook');

        $this->assertFalse(isset($socials->github));
        $this->assertSame(['facebook'], array_keys(iterator_to_array(new ArrayIterator($socials))));

        $socials->facebook->value = 'new';
        $socials->save();

        $socials = $this->socials('facebook', 'github');

        $this->assertSame('new', $socials->facebook->value);
        $this->assertSame('ghuser', $socials->github->value, 'The value of the removed website is lost.');

        // The clean-up of a user empties it too.
        $socials = $this->socials('facebook');
        $socials->clearValues();
        $socials->save();

        $this->assertSame('', $this->socials('facebook', 'github')->github->value);
    }
}
