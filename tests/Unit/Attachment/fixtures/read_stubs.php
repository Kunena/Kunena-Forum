<?php

/**
 * Stubs for the right to read an attachment: the classes of Joomla and of Kunena which KunenaAttachment::tryAuthorise() uses.
 */

namespace Joomla\CMS {
    class Factory
    {
        /** @var int[] The uploads which the session of the guest knows. */
        public static array $guestUploads = [];

        public static function getApplication(): object
        {
            return new class () {
                public function getUserState(string $key, mixed $default = null): mixed
                {
                    return $key === 'com_kunena.guest_uploads' ? Factory::$guestUploads : $default;
                }
            };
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
        public int $showImgForGuest = 1;

        public int $showFileForGuest = 1;

        public static function getInstance(): self
        {
            return new self();
        }
    }
}

namespace Kunena\Forum\Libraries\Exception {
    class KunenaExceptionAuthorise extends \Exception
    {
    }
}

namespace Kunena\Forum\Libraries\User {
    class KunenaUser
    {
        public int $id;

        public function __construct(public int $userid = 0)
        {
            $this->id = $userid;
        }

        public function exists(): bool
        {
            return $this->userid > 0;
        }
    }
}

namespace Kunena\Forum\Libraries\Forum\Message {

    use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;

    class KunenaMessage
    {
        /** @var string[] The actions which the attachment asked for. */
        public array $asked = [];

        public function __construct(private readonly bool $readable)
        {
        }

        public function tryAuthorise($action = 'read', $user = null, $throw = true): ?KunenaExceptionAuthorise
        {
            $this->asked[] = $action;

            return $this->readable ? null : new KunenaExceptionAuthorise('COM_KUNENA_NO_ACCESS', 403);
        }
    }
}
