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

// Stand-ins for the classes which the list of the banned users asks (loaded in a process of its own).

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($key): string
        {
            return $key;
        }
    }
}

namespace Kunena\Forum\Libraries\Exception {
    class KunenaExceptionAuthorise extends \Exception
    {
    }
}

namespace Kunena\Forum\Libraries\Controller {
    class KunenaControllerDisplay
    {
        protected $input;

        public $pagination;

        protected function before()
        {
            $this->input = new class () {
                public function getInt($name, $default = 0): int
                {
                    return $default;
                }
            };
        }

        public function getOptions(): object
        {
            return new class () {
                public function get($name, $default = null)
                {
                    return $default;
                }
            };
        }
    }
}

namespace Kunena\Forum\Libraries\Pagination {
    class KunenaPagination
    {
        public int $limitstart = 0;

        public int $limit = 30;

        public function __construct($total, $start, $limit)
        {
        }
    }
}

namespace Kunena\Forum\Libraries\User {
    class KunenaUser
    {
        public function __construct(private bool $exists, private bool $moderator)
        {
        }

        public function exists(): bool
        {
            return $this->exists;
        }

        public function isModerator(): bool
        {
            return $this->moderator;
        }
    }

    class KunenaUserHelper
    {
        public static bool $exists = false;

        public static bool $moderator = false;

        public static function getMyself(): KunenaUser
        {
            return new KunenaUser(self::$exists, self::$moderator);
        }

        public static function loadUsers(array $ids): void
        {
        }
    }

    class KunenaBan
    {
        public static int $asked = 0;

        public static function getBannedUsers($start = 0, $limit = 50): array
        {
            self::$asked++;

            return [];
        }
    }
}
