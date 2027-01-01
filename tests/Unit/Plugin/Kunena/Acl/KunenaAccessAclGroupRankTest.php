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

namespace Kunena\Tests\Unit\Plugin\Kunena\Acl;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaRankGroups;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Acl\Helper\KunenaAccessAcl;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * A category of a special rank is open to the users who have that rank by their Joomla user group (Ranks: "Joomla user
 * group"), as their rank is shown: the plugin read only the rank given to the user himself.
 */
final class KunenaAccessAclGroupRankTest extends UnitTestCase
{
    private const int VIP = 7;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        require_once Files::path('src/plugins/plg_kunena_acl/src/Helper/KunenaAccessAcl.php');
        $this->loadUserHelper();

        $this->saved = [
            'users' => (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->getValue(),
            'ranks' => (new ReflectionProperty(KunenaRankGroups::class, 'userRanks'))->getValue(),
            'acl'   => (new ReflectionProperty(KunenaAccessAcl::class, 'ranks'))->getValue(),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->setValue(null, $this->saved['users']);
            (new ReflectionProperty(KunenaRankGroups::class, 'userRanks'))->setValue(null, $this->saved['ranks']);
            (new ReflectionProperty(KunenaAccessAcl::class, 'ranks'))->setValue(null, $this->saved['acl']);
        }

        parent::tearDown();
    }

    public function testTheRankOfTheGroupOfTheUserOpensTheCategoryOfTheRank(): void
    {
        $this->assertTrue($this->hasVip(0, self::VIP), 'The rank of his group is VIP.');
        $this->assertTrue($this->hasVip(self::VIP, 0), 'The rank given to him is VIP.');
        $this->assertFalse($this->hasVip(0, 0), 'No rank.');
        $this->assertFalse($this->hasVip(3, self::VIP), 'The rank given to him goes before the rank of his group, as it is shown.');
        $this->assertTrue($this->hasVip(99, self::VIP), 'The rank given to him was deleted: he has the rank of his group, as it is shown.');
    }

    /**
     * Whether the user 5000 with the rank $rank and the rank of his group $groupRank gets into a category of the special rank VIP.
     * The minimum rank reached by posts is one which does not exist (no ranks are known): only the special rank lets him in.
     */
    private function hasVip(int $rank, int $groupRank): bool
    {
        $user         = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        $user->userid = 5000;
        $user->rank   = $rank;
        $user->posts  = 10;

        (new ReflectionProperty(KunenaUserHelper::class, '_instances'))->setValue(null, [5000 => $user]);
        (new ReflectionProperty(KunenaRankGroups::class, 'userRanks'))->setValue(null, [5000 => $groupRank]);

        $acl = (new ReflectionClass(KunenaAccessAcl::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaAccessAcl::class, 'ranks'))->setValue(null, [3 => (object) ['rankId' => 3, 'rankMin' => 0, 'rankSpecial' => 1], self::VIP => (object) ['rankId' => self::VIP, 'rankMin' => 0, 'rankSpecial' => 1]]);

        return self::invoke($acl, 'hasRank', 5000, 1, [self::VIP]);
    }

    /**
     * Loading KunenaUserHelper runs its initialize(), which makes the current user of the application: give it an application
     * without a user (a guest), the avatars of Kunena itself and an empty configuration, and take them back afterwards.
     */
    private function loadUserHelper(): void
    {
        if (class_exists(KunenaUserHelper::class, false)) {
            return;
        }

        $application = Factory::$application;
        $avatars     = new ReflectionProperty(KunenaAvatar::class, 'instance');
        $oldAvatars  = $avatars->getValue();
        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $oldConfig   = $config->getValue();
        $empty       = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($empty, []);

        $avatars->setValue(null, new KunenaAvatar());
        $config->setValue(null, $empty);
        $guest = $this->createStub(CMSApplicationInterface::class);
        $guest->method('getDispatcher')->willReturn(new Dispatcher());
        Factory::$application = $guest;

        try {
            class_exists(KunenaUserHelper::class);
        } finally {
            $avatars->setValue(null, $oldAvatars);
            $config->setValue(null, $oldConfig);
            Factory::$application = $application;
        }
    }
}
