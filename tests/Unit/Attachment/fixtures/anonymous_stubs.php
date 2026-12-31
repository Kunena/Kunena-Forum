<?php

/**
 * Kunena Component
 *
 * Stand-ins for Joomla, the message and the database object, for the tests of the files of an anonymous message.
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Joomla\CMS {
    class Factory
    {
        public static function getApplication()
        {
            return new class () {
                public function isClient($name)
                {
                    return $name === 'site';
                }
            };
        }

        public static function getContainer()
        {
            return new class () {
                public function get($name)
                {
                    return new class () {
                        public function get($name)
                        {
                            return false;
                        }
                    };
                }
            };
        }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function base()
        {
            return 'https://forum.example/';
        }
    }
}

namespace Kunena\Forum\Libraries\Route {
    class KunenaRoute
    {
        public static function _($url, $escape)
        {
            return $escape ? htmlspecialchars($url, ENT_COMPAT, 'UTF-8') : $url;
        }
    }
}

namespace Kunena\Forum\Libraries\Forum\Message {
    class KunenaMessage
    {
        public $userid = 0;

        public $found = true;

        public function exists()
        {
            return $this->found;
        }
    }

    abstract class KunenaMessageHelper
    {
        /** @var KunenaMessage[] */
        public static array $messages = [];

        public static function get($identifier = null)
        {
            return self::$messages[$identifier];
        }
    }
}

namespace Kunena\Forum\Libraries\Database {
    abstract class KunenaDatabaseObject
    {
        public $id = null;

        public static bool $stored = true;

        public function exists()
        {
            return true;
        }

        public function save()
        {
            return self::$stored;
        }
    }
}
