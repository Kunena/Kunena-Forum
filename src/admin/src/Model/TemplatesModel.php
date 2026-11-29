<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Client\ClientHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Pagination\Pagination;
use Joomla\Http\Http;
use Joomla\Http\Transport\Stream as StreamTransport;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Template\KunenaTemplateHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use stdClass;

/**
 * Templates Model for Kunena
 *
 * @since   Kunena 2.0
 */
class TemplatesModel extends AdminModel
{
    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @var CMSApplicationInterface|null
     * @since Kunena 2.0
     */
    private ?CMSApplicationInterface $app = null;

    /**
     * @var string
     * @since Kunena 2.0
     */
    private ?string $context = null;

    /**
     * @var string
     * @since Kunena 2.0
     */
    private ?array $cache = null;

    /**
     * The premium templates of the list, by name (a declared property: the model read it through the deprecated magic getter
     * of BaseDatabaseModel).
     *
     * @var    array
     * @since  Kunena 8.0
     */
    protected array $template = [];

    /**
     * @var KunenaConfig
     * @since Kunena 2.0
     */
    private ?KunenaConfig $config = null;

    /**
     * @var KunenaUser|null
     * @since Kunena 2.0
     */
    private ?KunenaUser $me = null;

    /**
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->app    = Factory::getApplication();
        $this->me     = KunenaUserHelper::getMyself();
        $this->config = KunenaFactory::getConfig();
    }

    /**
     * @see     FormModel::getForm()
     *
     * @param   array  $data      data
     *
     * @param   bool   $loadData  loadData
     *
     * @return Form|false
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function getForm($data = [], $loadData = true): Form|false
    {
        // Load the configuration definition file.
        $template = $this->getState('template');
        $xml      = KunenaTemplate::getInstance($template)->getConfigXml();

        // Get the form.
        $form = $this->loadForm('com_kunena_template', $xml, ['control' => 'jform', 'load_data' => $loadData, 'file' => false], true, '//config');

        if (empty($form)) {
            return false;
        }

        return $form;
    }

    /**
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTemplates(): array
    {
        // Get template xml file info
        $rows = KunenaTemplateHelper::parseXmlFiles();

        // Set dynamic template information
        foreach ($rows as $row) {
            $row->published = KunenaTemplateHelper::isDefault($row->directory);
        }

        $this->setState('list.total', \count($rows));

        if ($this->getState('list.limit')) {
            $rows = \array_slice($rows, $this->getState('list.start'), $this->getState('list.limit'));
        }

        return $rows;
    }

    /**
     * @return  boolean|stdClass
     *
     * @since   Kunena 6.0
     */
    public function getTemplateDetails()
    {
        $template = $this->app->getUserState('kunena.edit.template');
        $details  = KunenaTemplateHelper::parseXmlFile($template);

        if (empty($template)) {
            $template = $this->getState('template');
            $details  = KunenaTemplateHelper::parseXmlFile($template);
        }

        return $details;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function getFTPCredentials()
    {
        // Set FTP credentials, if given
        return ClientHelper::setCredentialsFromRequest('ftp');
    }

    /**
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public function getPagination(): Pagination
    {
        // Get a storage key.
        $store = $this->getStoreId('getPagination');

        // Try to load the data from internal storage.
        if (isset($this->cache[$store])) {
            return $this->cache[$store];
        }

        // Create the pagination object.
        $limit = (int) $this->getState('list.limit') - (int) $this->getState('list.links');
        $page  = new Pagination($this->getTotal(), $this->getStart(), $limit);

        // Add the object to the internal cache.
        $this->cache[$store] = $page;

        return $this->cache[$store];
    }

    /**
     * @param   string  $id  id
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function getStoreId($id = ''): string
    {
        // Add the list state to the store id.
        $id .= ':' . $this->getState('list.start');
        $id .= ':' . $this->getState('list.limit');
        $id .= ':' . $this->getState('list.ordering');
        $id .= ':' . $this->getState('list.direction');

        return md5($this->context . ':' . $id);
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    public function getTotal(): int
    {
        return $this->getState('list.total');
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    public function getStart(): int
    {
        return $this->getState('list.start');
    }

    /**
     * Method to call loadTemplatesXml() to return the details of premium templates
     *
     * @return array|false
     *
     * @throws Exception
     * @since Kunena 5.1
     */
    public function getTemplatesXml()
    {
        // Get template xml file info
        return self::loadPremiumTemplatesXml();
    }

    /**
     * Method to retrieve the list of premium templates from kunena.org by loading the xml file and create from xml file a stdClass
     *
     * @return array|false
     *
     * @since Kunena 5.1
     */
    protected function loadPremiumTemplatesXml()
    {
        $this->template = [];

        $url      = 'https://update.kunena.org/paidTemplatesK6.0.xml';
        $cacheKey = 'kunena_premium_templates_xml';
        $cacheId  = md5($cacheKey);

        // Retrieve the Joomla! cache controller to store data in Joomla! cache
        $cache = Factory::getContainer()
            ->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', ['defaultgroup' => 'com_kunena', 'lifetime' => 60]);

        $cached = $cache->get($cacheId, 'com_kunena');

        if ($cached !== false) {
            return $cached;
        }

        try {
            $transport = new StreamTransport([]);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            return false;
        }

        if (!$transport->isSupported()) {
            return false;
        }

        $options = ['timeout' => 10];
        $http    = new Http($options, $transport);

        try {
            $response = $http->get($url, [], 10);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            return false;
        }

        if ($response->getStatusCode() == '200') {
            $xml = simplexml_load_string($response->getBody());

            if ($xml) {
                foreach ($xml->templates as $template) {
                    foreach ($template as $temp) {
                        $attributes                  = $temp->attributes();
                        $temp                        = new stdClass();
                        $temp->name                  = (string) $attributes->name;
                        $temp->type                  = (string) $attributes->element;
                        $temp->created               = (string) $attributes->created;
                        $temp->author                = (string) $attributes->author;
                        $temp->version               = (string) $attributes->version;
                        $temp->description           = (string) $attributes->description;
                        $temp->detailsurl            = (string) $attributes->detailsurl;
                        $temp->price                 = (string) $attributes->price;
                        $temp->thumbnail             = (string) $attributes->thumbnail;
                        $temp->authorurl             = (string) $attributes->authorurl;
                        $temp->authoremail           = (string) $attributes->authoremail;
                        $this->template[$temp->name] = $temp;
                    }
                }

                // Store the data in the Joomla! cache
                $stored = $cache->store($this->template, $cacheId, 'com_kunena');

                if (!$stored) {
                    $this->app->enqueueMessage('To avoid timeout in order to use Joomla! cache you need to enable cache into Joomla! configuration', 'notice');
                }

                return $this->template;
            }
        }

        return false;
    }

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering   ordering
     * @param   string|null  $direction  direction
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        $this->context = 'com_kunena.admin.templates';

        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout = $app->getInput()->get('layout');

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        // Edit state information
        $value = $this->getUserStateFromRequest($this->context . '.edit', 'name', '', 'cmd');
        $this->setState('template', $value);

        if (empty($this->app->getUserState('kunena.edit.templatename'))) {
            $this->app->setUserState('kunena.edit.templatename', $value);
        }

        // List state information
        $value = $this->getUserStateFromRequest($this->context . '.list.limit', 'limit', $this->app->get('list_limit'), 'int');
        $this->setState('list.limit', $value);

        $value = $this->getUserStateFromRequest($this->context . '.list.ordering', 'filter_order', 'ordering', 'cmd');
        $this->setState('list.ordering', $value);

        $value = $this->getUserStateFromRequest($this->context . '.list.start', 'limitstart', 0, 'int');
        $this->setState('list.start', $value);
    }

    /**
     * @param   string  $key        key
     * @param   string  $request    request
     * @param   mixed   $default    default
     * @param   string  $type       type
     * @param   bool    $resetPage  resetPage
     *
     * @return  mixed|null
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getUserStateFromRequest(string $key, string $request, $default = null, $type = 'none', $resetPage = true)
    {
        $app      = Factory::getApplication();
        $input    = $app->getInput();
        $oldState = $app->getUserState($key);
        $curState = ($oldState !== null) ? $oldState : $default;
        $newState = $input->get($request, null, $type);

        if (($curState != $newState) && ($resetPage)) {
            $input->set('limitstart', 0);
        }

        // Save the new value only if it is set in this request.
        if ($newState !== null) {
            $app->setUserState($key, $newState);
        } else {
            $newState = $curState;
        }

        return $newState;
    }

    /**
     * @see     FormModel::loadFormData()
     * @return array
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected function loadFormData(): array
    {
        // Check the session for previously entered form data.
        $data = Factory::getApplication()->getUserState('com_kunena.edit.template.data', []);

        if (empty($data)) {
            $template = $this->getState('template');
            $data     = KunenaTemplate::getInstance($template)->params->toArray();
        }

        return $data;
    }
}
