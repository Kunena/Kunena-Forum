<?php

/**
 * Kunena Component
 *
 * Stand-ins for Joomla, the categories and the database, for the test of the categories of the latest messages.
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Joomla\CMS {
    class Factory
    {
        /** The database of the test: it keeps the conditions of the queries which are run. */
        public static $db;

        public static function getContainer()
        {
            return new class () {
                public function get($name)
                {
                    return Factory::$db;
                }
            };
        }

        public static function getApplication()
        {
            return new class () {
                public $input;

                public function __construct()
                {
                    $this->input = new class () {
                        public function getCmd($name)
                        {
                            return 'search';
                        }
                    };
                }
            };
        }
    }
}

namespace Kunena\Forum\Libraries\Forum\Category {
    abstract class KunenaCategoryHelper
    {
        /** The categories which the visitor may use. */
        public static array $allowed = [];

        public static function getCategories($ids = false, $reverse = false, $authorise = 'read')
        {
            return self::$allowed;
        }

        public static function getChildren($parents = 0, $levels = 0, $params = [])
        {
            return [];
        }
    }
}

namespace Kunena\Tests\Unit\Forum\Fixtures {
    class ReadableCategory
    {
        public function __construct(private int $id)
        {
        }

        public function isAuthorised($action)
        {
            return true;
        }

        public function getChannels()
        {
            return [$this->id => $this];
        }
    }

    class RecordingQuery
    {
        public array $conditions = [];

        public function where($condition)
        {
            $this->conditions[] = $condition;

            return $this;
        }

        public function __call($name, $arguments)
        {
            return $this;
        }
    }

    class RecordingDatabase
    {
        /** @var RecordingQuery[] */
        public array $queries = [];

        public function createQuery()
        {
            return new RecordingQuery();
        }

        public function getQuery($new = false)
        {
            return new RecordingQuery();
        }

        public function quoteName($name, $as = null)
        {
            return $name;
        }

        public function quote($value)
        {
            return "'" . $value . "'";
        }

        public function setQuery($query)
        {
            $this->queries[] = $query;
        }

        public function loadResult()
        {
            return 0;
        }
    }
}
