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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Kunena\Forum\Administrator\Model\ToolsModel;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;

/**
 * The tool which deletes a social network read the networks of the oldest user only: without any there, it said that none is configured.
 */
final class ToolsModelConfiguredSocialsTest extends LibraryTestCase
{
    public function testTheNetworksOfTheFirstUserWhoHasThem(): void
    {
        $this->insertRows('#__kunena_users', [['userid' => 1, 'socials' => null], ['userid' => 2, 'socials' => ''], ['userid' => 3, 'socials' => '{"mastodon":{"value":"a"}}']]);

        $model = (new ReflectionClass(ToolsModel::class))->newInstanceWithoutConstructor();
        $model->setDatabase($this->getDBDriver());

        $this->assertSame(['mastodon'], $model->getConfiguredSocials());
    }
}
