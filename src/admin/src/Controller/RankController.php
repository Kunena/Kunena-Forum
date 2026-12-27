<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Controller;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaRankGroups;
use RuntimeException;

/**
 * Kunena Rank Controller
 *
 * @since   Kunena 3.0
 */
class RankController extends AdminController
{
    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * Constructor.
     *
     * @param   array                $config   An optional associative array of configuration settings.
     *                                         Recognized key values include 'name', 'default_task', 'model_path', and
     *                                         'view_path' (this list is not meant to be comprehensive).
     *
     * @since   Kunena 2.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=ranks';
    }

    /**
     * Add a new rank
     *
     * @return  void
     *
     * @since   Kunena 2.0
     */
    public function add()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(Route::_('index.php?option=com_kunena&view=rank&layout=add', false));
    }

    /**
     * Save
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function save($key = null, $urlVar = null)
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $rankTitle   = trim((string) $this->app->getInput()->getString('rankTitle'));
        // The name of a file of the folder of the ranks: letters, digits, spaces, dots, dashes and brackets. A quote in it closed the
        // src of the image of the rank on every page which shows the rank.
        $rankImage   = (string) preg_replace('/[^\w\-. ()]/u', '', basename((string) $this->app->getInput()->getString('rankImage')));
        $rankSpecial = $this->app->getInput()->getInt('rankSpecial', 0);
        $rankMin     = $this->app->getInput()->getInt('rankMin');
        $rankid      = $this->app->getInput()->getInt('rankid', 0);
        $rankGroup   = $this->app->getInput()->getInt('rankGroup', 0);

        // The form asks for the title with a rule of the browser, which a space passes: a rank without a title was saved, and the list of
        // the ranks had no link to repair it.
        if ($rankTitle === '') {
            $this->app->enqueueMessage(Text::sprintf('JLIB_FORM_VALIDATE_FIELD_REQUIRED', Text::_('COM_KUNENA_RANKS_LABEL_TITLE')), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$rankid) {
            $query = $db->createQuery();

            // Insert columns.
            $columns = ['rankTitle', 'rankImage', 'rankSpecial', 'rankMin'];

            // Insert values.
            $values = [$db->quote($rankTitle), $db->quote($rankImage), $db->quote($rankSpecial), $db->quote($rankMin)];

            // Prepare the insert query.
            $query
                ->insert($db->quoteName('#__kunena_ranks'))
                ->columns($db->quoteName($columns))
                ->values(implode(',', $values));

            $db->setQuery($query);

            try {
                $db->execute();
                $rankid = (int) $db->insertid();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        } else {
            $query = $db->createQuery()
                ->update("{$db->quoteName('#__kunena_ranks')}")
                ->set("rankTitle={$db->quote($rankTitle)}")
                ->set("rankImage={$db->quote($rankImage)}")
                ->set("rankSpecial={$db->quote($rankSpecial)}")
                ->set("rankMin={$db->quote($rankMin)}")
                ->where("rankId={$db->quote($rankid)}");

            $db->setQuery($query);

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        // The user group which gets the rank (no group: the link is removed).
        try {
            KunenaRankGroups::setGroup((int) $rankid, $rankGroup);
        } catch (RuntimeException $e) {
            // Not saved: the message of the success came after the error.
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_RANK_SAVED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }
}
