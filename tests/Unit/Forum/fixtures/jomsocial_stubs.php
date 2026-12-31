<?php

namespace {
    class CFactory
    {
        public static function load($type, $name): void
        {
        }
    }

    class CActivityStream
    {
        public static array $removed = [];

        public static function remove($app, $cid): void
        {
            self::$removed[] = [$app, $cid];
        }
    }
}

namespace Joomla\CMS {
    /** The database with the view levels: 1 has the group Public, 2 Registered, 3 Special. */
    class Factory
    {
        public static function getContainer(): object
        {
            return new class () {
                private int $level = 0;

                public function __call($name, $arguments)
                {
                    if ($name === 'where') {
                        $this->level = (int) preg_replace('/\D/', '', $arguments[0]);
                    }

                    return $name === 'quoteName' ? $arguments[0] : $this;
                }

                public function loadResult(): string
                {
                    return ([1 => '[1]', 2 => '[2,6,8]'])[$this->level] ?? '[6,3,8]';
                }
            };
        }
    }
}

namespace Kunena\Forum\Libraries\Integration {
    class KunenaActivity
    {
    }
}

namespace Kunena\Forum\Libraries\Forum\Category {
    class KunenaCategory
    {
        public string $accesstype = 'joomla.level';

        public int $access;

        public int $pubAccess = 0;

        public int $pubRecurse = 0;

        public int $adminAccess = 0;

        public int $adminRecurse = 0;

        public function __construct(int $access)
        {
            $this->access = $access;
        }
    }
}

namespace Kunena\Forum\Libraries\Forum\Topic {
    use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;

    class KunenaTopic
    {
        public int $id;

        private int $access;

        public function __construct(int $id, int $access)
        {
            $this->id     = $id;
            $this->access = $access;
        }

        public function getCategory(): KunenaCategory
        {
            return new KunenaCategory($this->access);
        }
    }
}
