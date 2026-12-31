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

// Stand-ins for the classes which the widget "Who is online" asks (loaded in a process of its own).

namespace Kunena\Forum\Libraries\Controller {
    class KunenaControllerDisplay
    {
        public $config;

        protected function before()
        {
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
}

namespace Kunena\Forum\Libraries\Config {
    class KunenaConfig
    {
        public bool $showWhoIsOnline = true;

        public bool $userlistAllowed = true;

        public static function getInstance(): self
        {
            return new self();
        }
    }
}

namespace Kunena\Forum\Libraries\Factory {
    class KunenaFactory
    {
        public static function getProfile(): object
        {
            return new class () {
                public function getUserListURL(): string
                {
                    return '';
                }
            };
        }
    }
}

namespace Kunena\Forum\Libraries\User {
    class KunenaUser
    {
        public function __construct(public string $name, public int $showOnline, public int $status, public bool $moderator = false)
        {
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function exists(): bool
        {
            return true;
        }

        public function isModerator(): bool
        {
            return $this->moderator;
        }

        public function isAdmin(): bool
        {
            return false;
        }
    }

    class KunenaUserHelper
    {
        /** @var KunenaUser[] */
        public static array $users = [];

        public static KunenaUser $me;

        public static function getMyself(): KunenaUser
        {
            return self::$me;
        }

        public static function getOnlineUsers(): array
        {
            return self::$users;
        }

        public static function loadUsers(array $ids): void
        {
        }

        public static function get($id): KunenaUser
        {
            return self::$users[$id];
        }

        public static function getOnlineCount(): array
        {
            return ['user' => \count(self::$users), 'guest' => 4];
        }
    }
}
