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
