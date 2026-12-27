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
use Joomla\CMS\Client\ClientHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Pagination\Pagination;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Template\KunenaTemplateHelper;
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
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->app    = Factory::getApplication();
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

        $limit = (int) $this->getState('list.limit');

        if ($limit) {
            // A page beyond the end is the last page, as in the list of the categories: after the uninstall of the only template of the last
            // page the list was empty, also when it was opened again.
            if ((int) $this->getState('list.start') >= \count($rows)) {
                $this->setState('list.start', max(0, (int) (ceil(\count($rows) / $limit) - 1) * $limit));
            }

            $rows = \array_slice($rows, (int) $this->getState('list.start'), $limit);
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
     * The templates of kunena.org which fit this Kunena, for the list under the installed templates: those of the list of its
     * extensions directory (ExtensionsModel), each with the version installed here and what can be done (install, update or
     * installed). It replaced the premium templates of update.kunena.org/paidTemplatesK6.0.xml.
     *
     * @param   boolean  $refresh  Read the list of kunena.org again, not from the cache.
     *
     * @return  array{items: array<int, array<string, mixed>>, failure: string}  failure: why the list could not be read.
     *
     * @since   Kunena 8.0
     */
    public function getKunenaOrgTemplates(bool $refresh = false): array
    {
        $installed = [];

        foreach (KunenaTemplateHelper::parseXmlFiles() as $row) {
            $installed[(string) $row->directory] = (string) $row->version;
        }

        $catalog = new ExtensionsModel(['ignore_request' => true]);
        $items   = $catalog->getTemplates($installed, $refresh);

        return ['items' => $items, 'failure' => $catalog->getFailure()];
    }

    /**
     * Method to populate the model state automatically.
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

        // Another filter starts at the first page. One which is not in the request did not change: the next page never opened.
        if ($newState !== null && $curState != $newState && $resetPage) {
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
