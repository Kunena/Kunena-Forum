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

// Stand-ins for the classes which getAllowedCategories() asks (loaded in a process of its own).

namespace Joomla\CMS {
    class Factory
    {
        public static $application;

        public static function getApplication()
        {
            return self::$application;
        }
    }
}

namespace Joomla\Utilities {
    class ArrayHelper
    {
        public static function toInteger($array): array
        {
            return array_map('intval', $array);
        }
    }
}

namespace Kunena\Forum\Libraries\Profiler {
    class KunenaProfiler
    {
        public static function getInstance()
        {
            return null;
        }
    }
}

namespace Kunena\Forum\Libraries\User {
    class KunenaUser
    {
        public function __construct(public int $userid)
        {
        }

        public function exists(): bool
        {
            return $this->userid > 0;
        }

        public function isBanned(): bool
        {
            return false;
        }
    }
}

namespace Kunena\Forum\Libraries\Factory {
    class KunenaFactory
    {
        public static function getApplication(): object
        {
            return new class () {
                public function getUserState($key)
                {
                    return null;
                }

                public function setUserState($key, $value): void
                {
                }
            };
        }
    }
}

namespace Kunena\Forum\Libraries\Forum\Category {
    class KunenaCategoryHelper
    {
        public static array $categories = [];

        public static function getCategories($ids = false, $reverse = false, $authorise = 'read'): array
        {
            return self::$categories;
        }
    }
}
