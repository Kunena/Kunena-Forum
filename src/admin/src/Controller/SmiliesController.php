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
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Upload\KunenaUploadHelper;
use RuntimeException;

/**
 * Kunena Smileys Controller
 *
 * @since   Kunena 2.0
 */
class SmiliesController extends FormController
{
    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * Construct
     *
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=smilies';
    }

    /**
     * Add
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function add(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(Route::_('index.php?option=com_kunena&view=smiley&layout=add', false));
    }

    /**
     * Edit
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function edit($key = null, $urlVar = null): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        $id = array_shift($cid);

        if (!$id) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_SMILEYS_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(Route::_("index.php?option=com_kunena&view=smiley&layout=edit&id={$id}", false));
    }

    /**
     * Save
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function save($key = null, $urlVar = null): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // As it is typed: the filter of a string took "<3" for a tag, and the smiley was saved as "3" (the lists escape the code).
        $smileyCode        = trim((string) $this->input->post->get('smileyCode', '', 'raw'));
        $smileyLocation    = basename((string) $this->input->getString('smiley_url'));
        $smileyEmoticonBar = $this->input->getInt('smileyEmoticonBar', 0);
        $smileyId          = $this->input->getInt('smileyId', 0);
        $values            = ['id' => $smileyId, 'code' => $smileyCode, 'location' => $smileyLocation, 'emoticonbar' => $smileyEmoticonBar];

        if (empty($smileyCode)) {
            $this->refuse(Text::_('COM_KUNENA_SMILEY_SMILEY_CODE_CANNOT_BE_EMPTY'), $values);

            return;
        }

        // The columns have 12 (code) and 50 (file) characters: a longer value was the error of the database (Joomla runs it in
        // strict mode), shown as it came, and the smiley was not saved.
        if (mb_strlen($smileyCode) > 12 || mb_strlen($smileyLocation) > 50) {
            $this->refuse(Text::sprintf('COM_KUNENA_SMILEY_TOO_LONG', 12, 50), $values);

            return;
        }

        // Deleted meanwhile: the update changed no row, which is no error, and the smiley was told as saved.
        if ($smileyId) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_smileys'))
                ->where($db->quoteName('id') . ' = ' . (int) $smileyId);

            if (!$db->setQuery($query)->loadResult()) {
                $this->app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        if (!$smileyId) {
            try {
                // A new smiley comes last: MySQL does not allow a subquery on the same table in the insert
                $query = $db->createQuery()
                    ->select('MAX(' . $db->quoteName('ordering') . ')')
                    ->from($db->quoteName('#__kunena_smileys'));

                $ordering = (int) $db->setQuery($query)->loadResult() + 1;

                $query = $db->createQuery()
                    ->insert("{$db->quoteName('#__kunena_smileys')}")
                    ->set("code={$db->quote($smileyCode)}")
                    ->set("location={$db->quote($smileyLocation)}")
                    ->set("emoticonbar={$db->quote($smileyEmoticonBar)}")
                    ->set("ordering={$ordering}");

                $db->setQuery($query);
                $db->execute();
            } catch (RuntimeException $e) {
                $this->refuse($e->getMessage(), $values);

                return;
            }
        } else {
            $query = $db->createQuery()
                ->update("{$db->quoteName('#__kunena_smileys')}")
                ->set("code={$db->quote($smileyCode)}")
                ->set("location={$db->quote($smileyLocation)}")
                ->set("emoticonbar={$db->quote($smileyEmoticonBar)}")
                ->where("id={$db->quote($smileyId)}");

            $db->setQuery($query);

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->refuse($e->getMessage(), $values);

                return;
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_SMILEY_SAVED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Opens the form again with the values as typed: it went to the list, and everything had to be typed again.
     *
     * @param   string  $message  The reason.
     * @param   array   $values   The values of the form, with the id of the item (0: a new one).
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function refuse(string $message, array $values): void
    {
        $this->app->enqueueMessage($message, 'error');
        $this->app->setUserState('com_kunena.edit.smiley.data', $values);
        $layout = $values['id'] ? 'edit&id=' . (int) $values['id'] : 'add';
        $this->setRedirect(KunenaRoute::_('administrator/index.php?option=com_kunena&view=smiley&layout=' . $layout, false));
    }

    /**
     * Smiley upload
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function smileyUpload(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $file = $this->input->files->get('Filedata');

        // A smiley is a picture: the folder of the emoticons is served by the site, and an SVG or an HTML file with a script in
        // it would run in the browser of everyone who opens it.
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

        if (
            !\in_array($extension, ['gif', 'jpg', 'jpeg', 'png', 'webp'], true)
            || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || @getimagesize($file['tmp_name']) === false
        ) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_EMOTICONS_UPLOAD_ERROR_UNABLE'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Under a free name in the folder of the smileys: an existing smiley with the same name stays.
        $upload = KunenaUploadHelper::store($file, JPATH_ROOT . '/' . KunenaFactory::getTemplate()->getSmileyPath());

        if ($upload !== null) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_EMOTICONS_UPLOAD_SUCCESS'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_EMOTICONS_UPLOAD_ERROR_UNABLE'), 'error');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Remove
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function remove(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        // Without a chosen emoticon: the message said that it was deleted.
        if (!$cid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_SMILEYS_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cids = implode(',', $cid);

        if ($cids) {
            $query = $db->createQuery()
                ->delete()->from("{$db->quoteName('#__kunena_smileys')}")
                ->where("id IN ($cids)");

            $db->setQuery($query);

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_SMILEY_DELETED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Save the order of the smilies which the list sends over AJAX after a drag
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function saveorderajax(): void
    {
        if (!Session::checkToken('post') || !$this->app->getIdentity()->authorise('core.manage', 'com_kunena')) {
            $this->app->close();
        }

        // Get the arrays from the Request
        $pks   = ArrayHelper::toInteger($this->input->post->get('cid', [], 'array'));
        $order = ArrayHelper::toInteger($this->input->post->get('order', [], 'array'));

        $posted = [];

        foreach ($pks as $i => $pk) {
            if ($pk > 0 && isset($order[$i])) {
                $posted[$pk] = $order[$i];
            }
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        try {
            $query = $db->createQuery()
                ->select([$db->quoteName('id'), $db->quoteName('ordering')])
                ->from($db->quoteName('#__kunena_smileys'));

            $current = array_map('intval', $db->setQuery($query)->loadAssocList('id', 'ordering'));

            foreach (static::orderPositions($current, $posted) as $id => $position) {
                if ($current[$id] === $position) {
                    continue;
                }

                $query = $db->createQuery()
                    ->update($db->quoteName('#__kunena_smileys'))
                    ->set($db->quoteName('ordering') . ' = :ordering')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':ordering', $position, ParameterType::INTEGER)
                    ->bind(':id', $id, ParameterType::INTEGER);

                $db->setQuery($query)->execute();
            }
        } catch (RuntimeException) {
            $this->app->close();
        }

        echo '1';

        // Close the application
        $this->app->close();
    }

    /**
     * The positions of all the smilies after a drag: the posted orderings replace the stored ones of the smilies which exist,
     * then every smiley is numbered from 1 by (ordering, id), so that the gaps of a deletion and the duplicates go away.
     *
     * @param   array  $current  The stored orderings, [id => ordering].
     * @param   array  $posted   The posted orderings, [id => ordering].
     *
     * @return  array  [id => position]
     *
     * @since   Kunena 8.0
     */
    protected static function orderPositions(array $current, array $posted): array
    {
        $orderings = $current;

        foreach ($posted as $id => $ordering) {
            if (\array_key_exists($id, $orderings)) {
                $orderings[$id] = (int) $ordering;
            }
        }

        if (!$orderings) {
            return [];
        }

        $ids = array_keys($orderings);

        usort($ids, static fn ($a, $b) => [$orderings[$a], $a] <=> [$orderings[$b], $b]);

        return array_combine($ids, range(1, \count($ids)));
    }

    /**
     * Method to just redirect to main manager in case of use of cancel button
     *
     * @param   string|null  $key  key
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function cancel($key = null): void
    {
        $this->app->redirect(KunenaRoute::_($this->baseurl, false));
    }
}
