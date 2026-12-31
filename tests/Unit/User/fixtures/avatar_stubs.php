<?php

/**
 * Kunena Component
 *
 * Stand-ins for the user, the template and the texts, for the test of the class of the avatar.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Forum\Libraries\User {
    class KunenaUser
    {
        public function getName()
        {
            return 'Jane';
        }
    }
}

namespace Kunena\Forum\Libraries\Factory {
    abstract class KunenaFactory
    {
        public static string $icons = 'fa';

        public static function getTemplate()
        {
            $params = new class () {
                public function get($name, $default = null)
                {
                    return $name === 'topicicontype' ? KunenaFactory::$icons : $default;
                }
            };

            return (object) ['params' => $params];
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function sprintf($key, ...$values)
        {
            return implode(' ', $values);
        }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function root()
        {
            return 'https://example.org/';
        }
    }
}
