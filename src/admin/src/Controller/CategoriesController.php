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
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Administrator\Model\CategoriesModel;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tables\TableKunenaCategories;

/**
 * Kunena Categories Controller
 *
 * @property $me KunenaUser
 * @since   Kunena 2.0
 */
class CategoriesController extends KunenaController
{
    /**
     * @var     string
     * @since   Kunena 2.0.0-BETA2
     */
    protected mixed $baseurl = null;

    /**
     * @var     string
     * @since   Kunena 2.0.0-BETA2
     */
    protected mixed $baseurl2 = null;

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
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=categories';
    }

    /**
     * Lock
     *
     * @return  void
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function lock(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'locked', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Set variable
     *
     * @param   array   $cid       id
     * @param   string  $variable  variable
     * @param   string  $value     value
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 3.0
     */
    protected function setVariable(array $cid, string $variable, string $value): void
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');

            return;
        }

        $count = 0;
        $name  = null;

        $categories = KunenaCategoryHelper::getCategories($cid);

        foreach ($categories as $category) {
            if ($category->$variable == $value) {
                continue;
            }

            if (!$category->isAuthorised('admin')) {
                $this->app->enqueueMessage(
                    Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)),
                    'notice'
                );
            } elseif (!$category->isCheckedOut($this->me->userid)) {
                $category->$variable = $value;

                try {
                    $category->save();
                } catch (Exception $e) {
                    if (!empty($e->getMessage())) {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', $category->id, $this->escape($e->getMessage())),
                            'error'
                        );
                    } else {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED_WITH_NO_ERROR_REPORTED', $category->id),
                            'error'
                        );
                    }

                    continue;
                }

                // At this point the category should be saved without errors
                $count++;
                $name = $category->name;
            } else {
                $this->app->enqueueMessage(
                    Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)),
                    'notice'
                );
            }
        }

        if ($count == 1 && $name) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_SAVED', $this->escape($name)), 'success');
        }

        if ($count > 1) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORIES_SAVED', $count), 'success');
        }
    }

    /**
     * Unlock
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function unlock(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'locked', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Review
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function review(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'review', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Unreview
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function unreview(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'review', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Allow Anonymous
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function allowanonymous(): void
    {
        // Function renamed from allowAnonymous in Kunena 6.3.0-BETA3 as this name collides with table
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'allowAnonymous', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Deny Anonymous
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function denyanonymous(): void
    {
        // Function renamed from denyAnonymous in Kunena 6.3.0-BETA3 as this name collides with table
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'allowAnonymous', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Allow Polls
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function allowpolls(): void
    {
        // Function renamed from allowPolls in Kunena 6.3.0-BETA3 as this name collides with table
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'allowPolls', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Deny Polls
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function denypolls(): void
    {
        // Function renamed from denyPolls in Kunena 6.3.0-BETA3 as this name collides with table
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'allowPolls', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Publish
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function publish(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'published', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Unpublish
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function unpublish(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'published', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Add
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function add()
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $id = array_shift($cid);
        $this->setRedirect(KunenaRoute::_("administrator/index.php?option=com_kunena&view=category&layout=create&catid={$id}", false));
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
     * @since   Kunena 2.0.0-BETA2
     */
    public function edit($key = null, $urlVar = null)
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $id = array_shift($cid);

        if (!$id) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(KunenaRoute::_("administrator/index.php?option=com_kunena&view=category&layout=edit&catid={$id}", false));
    }

    /**
     * Remove
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function delete()
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $count = 0;
        $name  = null;

        $categories = KunenaCategoryHelper::getCategories($cid);

        foreach ($categories as $category) {
            if (!$category->isAuthorised('admin')) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)), 'error');
            } elseif ($category->isSection() && $this->hasChildren((int) $category->id)) {
                // The categories of a deleted section go to its parent, the root: they became sections, which have no topics, and
                // their topics could not be reached any more. They are moved or deleted first.
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_SECTION_NOT_EMPTY', $this->escape($category->name)), 'error');
            } elseif (!$category->isCheckedOut($this->me->userid)) {
                try {
                    // A delete which the database refused (another request holds the row) is a false: the category was "deleted", and still there.
                    if (!$category->delete()) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }
                } catch (Exception $e) {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_DELETE_FAILED', $this->escape($e->getMessage())), 'error');

                    continue;
                }

                // At this point the category should be deleted without errors
                $count++;
                $name = $category->name;
            } else {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');
            }
        }

        if ($count == 1 && $name) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_DELETED', $this->escape($name)), 'success');
        }

        if ($count > 1) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORIES_DELETED', $count), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Whether a category has subcategories, published or not.
     *
     * @param   int  $id  The category.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function hasChildren(int $id): bool
    {
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__kunena_categories'))
            ->where($this->db->quoteName('parentid') . ' = ' . $id);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }

    /**
     * Cancel
     *
     * @param   string|null  $key  key
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function cancel($key = null)
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $id = $this->input->getInt('catid', 0);

        $category = KunenaCategoryHelper::get($id);

        if (!$category->isAuthorised('admin')) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)), 'error');
        } elseif (!$category->isCheckedOut($this->me->userid)) {
            $category->checkIn();
        } else {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Save order
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function saveOrder()
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid   = $this->input->get('cid', [], 'array');
        $cid   = ArrayHelper::toInteger($cid);
        $order = $this->input->get('order', [], 'array');
        $order = ArrayHelper::toInteger($order);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $success = false;

        $categories = KunenaCategoryHelper::getCategories($cid);

        foreach ($categories as $category) {
            if (!isset($order[$category->id]) || $category->ordering == $order[$category->id]) {
                continue;
            }

            if (!$category->getParent()->isAuthorised('admin')) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->getParent()->name)), 'error');
            } elseif (!$category->isCheckedOut($this->me->userid)) {
                $category->ordering = $order[$category->id];

                try {
                    $category->save();
                    $success = true;
                } catch (Exception $e) {
                    if (!empty($e->getMessage())) {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', $category->id, $this->escape($e->getMessage())),
                            'error'
                        );
                    } else {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED_WITH_NO_ERROR_REPORTED', $category->id),
                            'error'
                        );
                    }
                }
            } else {
                $this->app->enqueueMessage(
                    Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)),
                    'notice'
                );
            }
        }

        if ($success) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_NEW_ORDERING_SAVED'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to save the submitted ordering values for records via AJAX.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function saveorderajax(): void
    {
        if (!Session::checkToken('post')) {
            $this->app->close();
        }

        $db          = Factory::getContainer()->get(DatabaseInterface::class);
        $tableObject = new TableKunenaCategories($db);

        // Get the arrays from the Request
        $pks   = ArrayHelper::toInteger($this->input->post->get('cid', [], 'array'));
        $order = ArrayHelper::toInteger($this->input->post->get('order', [], 'array'));

        // User needs to be admin in the parent of every category being reordered
        foreach ($pks as $pk) {
            $category = KunenaCategoryHelper::get($pk);

            if (!$category->exists() || !$category->getParent()->isAuthorised('admin')) {
                $this->app->close();
            }
        }

        // Get the model
        $model = new CategoriesModel();

        // Save the ordering
        $return = $model->saveOrder($tableObject, $pks, $order);

        if ($return) {
            echo "1";
        }

        // Close the application
        $this->app->close();
    }

    /**
     * Proxy for getModel.
     *
     * @param   string  $name    The model name. Optional.
     * @param   string  $prefix  The class prefix. Optional.
     * @param   array   $config  Configuration array for model. Optional.
     *
     * @return  object  The model.
     *
     * @since   1.6
     */
    public function getModel($name = 'Categories', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Order Up
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function orderup(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->orderUpDown((int) array_shift($cid), -1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Order Up Down
     *
     * @param   integer  $id         id
     * @param   integer  $direction  direction
     *
     * @return  void
     *
     * @since   Kunena 3.0
     */
    protected function orderUpDown(int $id, int $direction): void
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');

        if (!$id) {
            return;
        }

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        $category = KunenaCategoryHelper::get($id);

        if (!$category->getParent()->isAuthorised('admin')) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->getParent()->name)), 'error');

            return;
        }

        if ($category->isCheckedOut($this->me->userid)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');

            return;
        }

        $row = new TableKunenaCategories($this->db);
        $row->load($id);

        // Ensure that we have the right ordering
        $where = 'parentid=' . $this->db->quote($row->parentid);
        $row->reOrder();
        $row->move($direction, $where);
    }

    /**
     * Order Down
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function orderdown(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->orderUpDown((int) array_shift($cid), 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to archive one or multiples categories
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function archive(): void
    {
        $cid = $this->input->get('cid', [], 'array');

        // Also without a chosen category, as the other tasks: it gives the reason, and goes back to the list (the page was empty).
        $this->setVariable(ArrayHelper::toInteger($cid), 'published', 2);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to put in trash one or multiple categories
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function trash(): void
    {
        $cid = $this->input->get('cid', [], 'array');

        // Also without a chosen category, as the other tasks: it gives the reason, and goes back to the list (the page was empty).
        $this->setVariable(ArrayHelper::toInteger($cid), 'published', -2);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to do batch process on selected categories: move them, set their access level, or both.
     *
     * @return bool
     *
     * @since   Kunena 5.1.0
     * @throws Exception
     */
    public function batchcategories(): bool
    {
        // Function renamed from batchCategories in Kunena 6.3.0-BETA3 as this name collides with view / model
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            // Back to the list: without a redirect the page was empty (no list, no toolbar).
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        $cid       = $this->input->get('cid', '', 'array');
        $catParent = $this->input->getInt('batch_catid_target', 0);
        $batch     = $this->input->get('batch', [], 'array');
        $level     = $batch['assetgroup_id'] ?? '';
        $level     = $level === '' ? null : (int) $level;
        // The batch moves the categories (to a chosen target) and/or sets their access level (to a chosen level).
        // A form without the radio "move" checked still moves to the chosen target, the only move action.
        $task      = $this->input->getString('move_copy', 'move') ?: 'move';

        if (empty($cid) || ($catParent == 0 && $level === null)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORIES_LABEL_BATCH_NOT_SELECTED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        $cid = ArrayHelper::toInteger($cid);

        // Only a global admin can change the access, and only to an existing Joomla access level
        if ($level !== null) {
            if (!$this->me->isAdmin()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_NO_ADMIN'), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return false;
            }

            $query = $this->db->createQuery()
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__viewlevels'))
                ->where($this->db->quoteName('id') . ' = :level')
                ->bind(':level', $level, ParameterType::INTEGER);
            $this->db->setQuery($query);

            if (!(int) $this->db->loadResult()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_INVALID'), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return false;
            }
        }

        if ($catParent) {
            // User needs to be admin in the target category and in the current parent of every moved category
            $target = KunenaCategoryHelper::get($catParent);

            // A target which does not exist: isAdmin() of it is the check of a global administrator, and the move wrote that id as
            // the parent (the categories were lost under no parent).
            if (!$target->exists() || !$this->me->isAdmin($target)) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape((string) $target->name)), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return false;
            }

            foreach ($cid as $cat) {
                $category = KunenaCategoryHelper::get($cat);

                if (!$category->exists() || !$this->me->isAdmin($category->getParent())) {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape((string) $category->name)), 'error');
                    $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                    return false;
                }
            }
        }

        // The access level is saved before the move: save() writes the whole category, and the move does not update its parentid
        if ($level !== null) {
            $count = 0;

            foreach (KunenaCategoryHelper::getCategories($cid) as $category) {
                if ($category->accesstype == 'joomla.level' && (int) $category->access == $level) {
                    continue;
                }

                if ($category->isCheckedOut($this->me->userid)) {
                    $this->app->enqueueMessage(
                        Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)),
                        'notice'
                    );

                    continue;
                }

                $category->accesstype = 'joomla.level';
                $category->access     = $level;

                try {
                    $category->save();
                } catch (Exception $e) {
                    if (!empty($e->getMessage())) {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', $category->id, $this->escape($e->getMessage())),
                            'error'
                        );
                    } else {
                        $this->app->enqueueMessage(
                            Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED_WITH_NO_ERROR_REPORTED', $category->id),
                            'error'
                        );
                    }

                    continue;
                }

                $count++;
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_CATEGORIES_LABEL_BATCH_ACCESS_SUCCESS', $count), $count ? 'success' : 'notice');
        }

        if ($catParent && $task == 'move') {
            $failed = false;
            $moved  = false;

            foreach ($cid as $cat) {
                // A category cannot become a child of itself or of one of its own descendants.
                $isLoop = false;

                for ($ancestor = $target, $guard = 0; $ancestor && $ancestor->id && $guard < 100; $ancestor = $ancestor->getParent(), $guard++) {
                    if ($ancestor->id == $cat) {
                        $isLoop = true;
                        break;
                    }
                }

                if ($isLoop) {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORIES_LABEL_BATCH_MOVE_INTO_CHILD'), 'error');

                    continue;
                }

                if ($catParent != $cat) {
                    // The save of the category, as the batch of the access and the form: the events of the save (Smart Search
                    // reindexes the posts of a category under a parent which is not published) did not run for an update in SQL.
                    $category           = KunenaCategoryHelper::get((int) $cat);

                    // Not a category which another admin edits, as the batch of the access: his save put it back under its old
                    // parent (the form posts the parent which it showed).
                    if ($category->isCheckedOut($this->me->userid)) {
                        $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');

                        continue;
                    }

                    // After the categories of its new parent: it kept its place among its old siblings, the same number as one of
                    // its new siblings, and the save, which orders them again, left the order of the two to the database.
                    if ((int) $category->parentid !== (int) $catParent) {
                        $category->ordering = 99999;
                    }

                    $category->parentid = (int) $catParent;

                    try {
                        $category->save();
                        $moved = true;
                    } catch (Exception $e) {
                        // The other categories are moved all the same, and the page is the list: the batch stopped half done on an
                        // empty page.
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                        $failed = true;

                        continue;
                    }
                }
            }

            // The places in the new parent (as a move in the form of the category does): a moved category kept the place which it
            // had among its old siblings, the same as one of its new siblings, and the order of the list changed with every save.
            (new TableKunenaCategories($this->db))->reOrder('parentid=' . $this->db->quote(\intval($catParent)));

            if ($moved && !$failed) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORIES_LABEL_BATCH_MOVE_SUCCESS'), 'success');
            }
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

        return true;
    }
}
