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

use Exception;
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
        $rankMin     = trim((string) $this->app->getInput()->getString('rankMin')) ?: '0';
        $rankid      = $this->app->getInput()->getInt('rankid', 0);
        $rankGroup   = $this->app->getInput()->getInt('rankGroup', 0);

        $imageValid = $rankImage === basename((string) $this->app->getInput()->getString('rankImage'));
        $values     = [
            'id'          => $rankid,
            'rankTitle'   => $rankTitle,
            'rankImage'   => $imageValid ? $rankImage : '',
            'rankSpecial' => $rankSpecial,
            'rankMin'     => $rankMin,
            'rankGroup'   => $rankGroup,
        ];

        // The form asks for the title with a rule of the browser, which a space passes: a rank without a title was saved, and the list of
        // the ranks had no link to repair it.
        if ($rankTitle === '') {
            $this->refuse(Text::sprintf('JLIB_FORM_VALIDATE_FIELD_REQUIRED', Text::_('COM_KUNENA_RANKS_LABEL_TITLE')), $values);

            return;
        }

        // A whole number which fits the column: "1.000" was saved as 1, so everybody had the rank from the first post. And the image as it was
        // chosen: a name with other characters was changed without a word, to a file which is not there. The title in the 255 characters of its
        // column: a longer one was the error of the database.
        foreach (
            [
                'COM_KUNENA_RANKS'      => mb_strlen($rankTitle) <= 255,
                'COM_KUNENA_RANKSMIN'   => ctype_digit($rankMin) && \strlen($rankMin) < 9 && (int) $rankMin <= 16777215,
                'COM_KUNENA_RANKSIMAGE' => $imageValid,
            ] as $label => $valid
        ) {
            if (!$valid) {
                $this->refuse(Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', Text::_($label)), $values);

                return;
            }
        }

        // Deleted meanwhile: the update changed no row, which is no error, and the rank was told as saved.
        if ($rankid) {
            $query = $db->createQuery()
                ->select($db->quoteName('rankId'))
                ->from($db->quoteName('#__kunena_ranks'))
                ->where($db->quoteName('rankId') . ' = ' . (int) $rankid);

            if (!$db->setQuery($query)->loadResult()) {
                $this->app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        if (!$rankid) {
            $query = $db->createQuery();

            // Insert columns.
            $columns = ['rankTitle', 'rankImage', 'rankSpecial', 'rankMin'];

            // Insert values (not in $values: a refused save shows the form with those, and the one of a new rank was empty).
            $row = [$db->quote($rankTitle), $db->quote($rankImage), $db->quote($rankSpecial), $db->quote($rankMin)];

            // Prepare the insert query.
            $query
                ->insert($db->quoteName('#__kunena_ranks'))
                ->columns($db->quoteName($columns))
                ->values(implode(',', $row));

            $db->setQuery($query);

            try {
                $db->execute();
                $rankid = (int) $db->insertid();
            } catch (RuntimeException $e) {
                $this->refuse($e->getMessage(), $values);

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
                $this->refuse($e->getMessage(), $values);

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

    /**
     * Opens the form again with the values as typed: it went to the list, and everything had to be typed again.
     *
     * @param   string  $message  The reason.
     * @param   array   $values   The values of the form, with the id of the item (0: a new one).
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function refuse(string $message, array $values): void
    {
        $this->app->enqueueMessage($message, 'error');
        $this->app->setUserState('com_kunena.edit.rank.data', $values);
        $layout = $values['id'] ? 'edit&id=' . (int) $values['id'] : 'add';
        $this->setRedirect(KunenaRoute::_('administrator/index.php?option=com_kunena&view=rank&layout=' . $layout, false));
    }
}
