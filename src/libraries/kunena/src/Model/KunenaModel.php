<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Framework
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Model for Kunena
 *
 * @since   Kunena 2.0
 */
class KunenaModel extends BaseDatabaseModel
{
    /**
     * @var     object JSite|JAdministrator
     * @since   Kunena 6.0
     */
    public mixed $app = null;

    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     KunenaConfig
     * @since   Kunena 6.0
     */
    public mixed $config = null;

    /**
     * @var     object Registry
     * @since   Kunena 6.0
     */
    public mixed $params = [];

    /**
     * @var     Input
     * @since   Kunena 6.0
     */
    protected mixed $input = null;

    /**
     * @var     InputFilter
     * @since   Kunena 6.0
     */
    protected mixed $filter = null;

    /**
     * @since   Kunena 6.0
     */
    protected $state = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $embedded = false;

    /**
     * @param   array                                             $config   config
     * @param   MVCFactoryInterface|null  $factory  factory
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $this->option = 'com_kunena';
        parent::__construct($config, $factory);

        $this->app    = Factory::getApplication();
        $this->me     = KunenaUserHelper::getMyself();
        $this->config = KunenaFactory::getConfig();
        $this->input  = $this->app->getInput();
    }

    /**
     * Escapes a value for output in a view script.
     *
     * @param   mixed  $var  The output to escape.
     *
     * @return  string The escaped value.
     *
     * @since   Kunena 6.0
     */
    public function escape($var)
    {
        return htmlspecialchars($var, ENT_COMPAT, 'UTF-8');
    }

    /**
     * @param   string  $name     name
     * @param   bool    $default  default
     * @param   string  $hash     hash
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getBool(string $name, $default = false, $hash = 'request')
    {
        return $this->getVar($name, $default, $hash, 'bool');
    }

    /**
     * @param   string  $name     name
     * @param   string  $default  default
     * @param   string  $hash     hash
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getCmd(string $name, $default = '', $hash = 'request')
    {
        $value = $this->getVar($name, $default, $hash, 'cmd');

        // A list in the request (id[]=1) is no value: the default is used.
        return \is_array($value) ? $default : $value;
    }

    /**
     * @param   string  $name     name
     * @param   float   $default  default
     * @param   string  $hash     hash
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getFloat(string $name, $default = 0.0, $hash = 'request')
    {
        return $this->getVar($name, $default, $hash, 'float');
    }

    /**
     * @param   string  $name     name
     * @param   int     $default  default
     * @param   string  $hash     hash
     *
     * @return  integer  The integer of the request (the filter int of Joomla), or the default.
     *
     * An integer carries no text, so it is safe for every use (for the taint analysis of Psalm):
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     * @psalm-taint-escape sql
     * @psalm-taint-escape file
     * @psalm-taint-escape include
     * @psalm-taint-escape callable
     * @psalm-taint-escape shell
     * @psalm-taint-escape header
     * @psalm-taint-escape cookie
     * @psalm-taint-escape ssrf
     *
     * @since   Kunena 6.0
     */
    protected function getInt(string $name, $default = 0, $hash = 'request')
    {
        $value = $this->getVar($name, $default, $hash, 'int');

        // A list in the request (id[]=1) is no value: the default is used. The cast also tells Psalm that no text is left.
        return (int) (\is_array($value) ? $default : $value);
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    public function getItemid(): int
    {
        $Itemid = 0;

        if (!$this->embedded) {
            $active = $this->app->getMenu()->getActive();
            $Itemid = $active ? (int) $active->id : 0;
        }

        return $Itemid;
    }

    /**
     * @return  Registry
     *
     * @since   Kunena 6.0
     */
    protected function getParameters()
    {
        if (!$this->params) {
            $this->params = ComponentHelper::getParams('com_kunena');
        }

        return $this->params;
    }

    /**
     * @param   string  $name     name
     * @param   string  $default  default
     * @param   string  $hash     hash
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getString(string $name, $default = '', $hash = 'request')
    {
        $value = $this->getVar($name, $default, $hash, 'string');

        // A list in the request (id[]=1) is no value: the default is used.
        return \is_array($value) ? $default : $value;
    }

    /**
     * @param   string  $key      key
     * @param   string  $request  request
     * @param   mixed   $default  default
     * @param   string  $type     type
     *
     * @return  mixed|object
     *
     * @since   Kunena 6.0
     */
    protected function getUserStateFromRequest(string $key, string $request, $default = null, $type = 'none')
    {
        // If we are not in embedded mode, get variable from application
        if (!$this->embedded) {
            return $this->app->getUserStateFromRequest($key, $request, $default, $type);
        }

        // Embedded models/views do not have user state -- all variables come from parameters
        return $this->getVar($request, $default, 'request', $type);
    }

    /**
     * @param   string  $name     name
     * @param   mixed   $default  default
     * @param   string  $hash     hash
     * @param   string  $type     type
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getVar(string $name, $default = null, $hash = 'request', $type = 'none')
    {
        // If we are not in embedded mode, get variable from request
        if (!$this->embedded) {
            if ($hash == 'request') {
                return $this->input->get($name, $default, $type);
            }

            return $this->input->{$hash}->get($name, $default, $type);
        }

        return $this->filter->clean($this->params->get($name, $default), $type);
    }

    /**
     * @param   string  $name     name
     * @param   string  $default  default
     * @param   string  $hash     hash
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getWord(string $name, $default = '', $hash = 'request')
    {
        $value = $this->getVar($name, $default, $hash, 'word');

        // A list in the request (id[]=1) is no value: the default is used.
        return \is_array($value) ? $default : $value;
    }

    /**
     * The number of rows of the list. "RSS Limit" 0 or empty is no limit: a feed gets the most which the option allows, not a page of the list, and not all the
     * topics of a large forum, which each request would read.
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    protected function listLimit(): int
    {
        $limit = (int) $this->getState('list.limit');

        return $limit < 1 && $this->getState('format') === 'feed' ? 999 : $limit;
    }

    /**
     * @param   array|Registry  $params    params
     * @param   bool            $embedded  embedded
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function initialize($params = [], $embedded = true): void
    {
        if ($embedded) {
            $this->embedded = true;
            $this->setState('embedded', true);
            $this->filter = InputFilter::getInstance();
        }

        if ($params instanceof Registry) {
            $this->params = $params;
        } else {
            $this->params = new Registry($params);
        }
    }
}
