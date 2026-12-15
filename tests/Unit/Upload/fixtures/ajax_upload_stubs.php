<?php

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

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($message)
        {
            return $message;
        }

        public static function sprintf($message, ...$args)
        {
            return $message;
        }
    }
}

namespace Joomla\CMS\Session {
    class Session
    {
        public static function checkToken($method)
        {
            return true;
        }
    }
}

namespace Joomla\String {
    class StringHelper
    {
        public static function substr($string, $start, $length = null)
        {
            return mb_substr($string, $start, $length);
        }

        public static function strlen($string)
        {
            return mb_strlen($string);
        }

        public static function strtolower($string)
        {
            return mb_strtolower($string);
        }
    }
}

namespace Kunena\Forum\Libraries\Controller {
    class KunenaController
    {
        public $input;
    }
}

namespace Kunena\Forum\Libraries\Factory {
    class KunenaFactory
    {
        public static $user;

        public static function getUser($id)
        {
            return self::$user;
        }
    }
}

namespace Kunena\Forum\Libraries\File {
    class KunenaFile
    {
        public static function getMime($file)
        {
            return 'image/png';
        }
    }
}

namespace Kunena\Forum\Libraries\Config {
    class KunenaConfig
    {
        public static function getInstance()
        {
            return (object) ['avatarSize' => 1024];
        }
    }
}
