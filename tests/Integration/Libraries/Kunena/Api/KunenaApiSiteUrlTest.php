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

namespace Kunena\Tests\Integration\Libraries\Kunena\Api;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Api\KunenaApi;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The links to the site which the API makes, also those in the e-mails to the subscribers of a topic: they have the host of the
 * request, which the client chooses, although the site has its address in the configuration.
 */
final class KunenaApiSiteUrlTest extends LibraryTestCase
{
    public function testTheConfiguredAddressOfTheSiteIsUsed(): void
    {
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('https://client.example/api/index.php/v1/kunena/replies')]);

        // The router of the site: Joomla puts the host of the request in front of its address.
        $router = $this->createStub(SiteRouter::class);
        $router->method('build')->willReturnCallback(static fn (): Uri => new Uri('https://client.example/forum/topic/1'));
        $this->replace(Route::class, '_router', ['site' => $router]);

        foreach (['https://site.example:8443/forum' => 'https://site.example:8443', '' => 'https://client.example'] as $address => $host) {
            $application = $this->createStub(CMSApplicationInterface::class);
            $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'api');
            $application->method('get')->willReturnCallback(static fn ($key, $default = null) => $key === 'live_site' ? $address : $default);
            Factory::$application = $application;

            $this->assertSame($host . '/forum/topic/1', KunenaApi::siteUrl('index.php?option=com_kunena&view=topic&id=1'));
        }
    }
}
