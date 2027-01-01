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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Exception\KunenaValidationException;
use Kunena\Forum\Libraries\User\KunenaUserBadges;

/**
 * Badges Model for Kunena: the badges are kept in the parameters of the component.
 *
 * @since   Kunena 8.0
 */
class BadgesModel extends AdminModel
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
     * @param   array    $data      data
     * @param   boolean  $loadData  load data
     *
     * @return  Form|false
     *
     * @since   Kunena 8.0
     */
    public function getForm($data = [], $loadData = true)
    {
        return $this->loadForm('com_kunena.badges', 'badges', ['control' => 'jform', 'load_data' => $loadData]);
    }

    /**
     * The data of the form: the defined badges.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    protected function loadFormData()
    {
        // The rows of a save which was refused (BadgesController::save()), once: who left the page by the menu saw them the next time as if
        // they were the saved ones.
        $app  = Factory::getApplication();
        $data = $app->getUserState('com_kunena.edit.badges.data', []);

        if (!empty($data)) {
            $app->setUserState('com_kunena.edit.badges.data', null);
        } else {
            $data = ['badges' => KunenaUserBadges::getDefinitions()];
        }

        return $data;
    }

    /**
     * Save the badges in the parameters of the component.
     *
     * @param   array  $data  The data of the form.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public function save($data)
    {
        $rows = [];

        // An id is kept as text, no id as an empty text.
        $id = static fn (int $value): string => $value > 0 ? (string) $value : '';

        foreach ((array) ($data['badges'] ?? []) as $row) {
            $row   = (array) $row;
            $title = trim((string) ($row['title'] ?? ''));

            // A badge needs a label and a user group or a rank. A row without a label is an empty row of the form; a label without
            // a group and a rank is refused: it was saved ("Badges saved"), and was gone when the page came back (the badges read
            // leave such a row out).
            if ($title === '') {
                continue;
            }

            if ((int) ($row['usergroup'] ?? 0) <= 0 && (int) ($row['rank'] ?? 0) <= 0) {
                throw new KunenaValidationException([Text::sprintf('COM_KUNENA_A_BADGES_ERROR_NO_GROUP_NOR_RANK', htmlspecialchars($title, ENT_QUOTES, 'UTF-8'))]);
            }

            $rows['badges' . \count($rows)] = [
                'title'     => $title,
                'color'     => preg_match('/^#[0-9a-f]{6}$/i', (string) ($row['color'] ?? '')) ? $row['color'] : '#0d6efd',
                'usergroup' => $id((int) ($row['usergroup'] ?? 0)),
                'rank'      => $id((int) ($row['rank'] ?? 0)),
            ];
        }

        $params = ComponentHelper::getParams('com_kunena');
        $params->set('badges', $rows);
        $json = $params->toString();

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = :params')
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_kunena'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->bind(':params', $json);

        // An error of the database goes up as it is: the controller catches it (setError() is deprecated).
        $db->setQuery($query)->execute();

        // Joomla keeps the parameters of the components in its cache when the cache of the site is on: without emptying it, the
        // forum showed the old badges, and the next save of the parameters (the socials, the options) wrote them back.
        KunenaCacheHelper::clear();

        return true;
    }
}
