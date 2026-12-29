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
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryTranslation;
use RuntimeException;

/**
 * Category Model for Kunena
 *
 * @since  6.0
 */
class CategoryModel extends CategoriesModel
{
    use RefusedFormTrait;

    /**
     * @var     KunenaCategory
     * @since   Kunena 6.0
     */
    protected mixed $internalAdminCategory = false;

    /**
     * @return  boolean|KunenaCategory|void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getAdminCategory()
    {
        $category = KunenaCategoryHelper::get($this->getState($this->getName() . '.id'));

        if (!$this->me->isAdmin($category)) {
            return false;
        }

        if ($this->internalAdminCategory === false) {
            if ($category->exists()) {
                if (!$category->isCheckedOut($this->me->userid)) {
                    $category->checkout($this->me->userid);
                }
            } else {
                // New category is by default child of the first section -- this will help new users to do it right
                $db = $this->getDatabase();

                $query = $db->createQuery()
                    ->select('a.id, a.name')
                    ->from("{$db->quoteName('#__kunena_categories')} AS a")
                    ->where($db->quoteName('parentid') . '=' . $db->quote('0'))
                    ->where($db->quoteName('id') . '!=' . $db->quote($category->id))
                    ->order('ordering');

                $db->setQuery($query);

                try {
                    $this->sections = $db->loadObjectList();
                } catch (RuntimeException $e) {
                    Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');

                    return;
                }

                $category->parentid     = $this->getState('item.parent_id');
                $category->published    = 0;
                $category->ordering     = 9999;
                $category->pubRecurse   = 1;
                $category->adminRecurse = 1;
                $category->accesstype   = 'joomla.level';
                $category->access       = 1;
                $category->pubAccess    = 1;
                $category->adminAccess  = 8;
            }

            // The values of a save which was refused, in a copy: the category itself stays as it is stored.
            $refused = $this->getRefused('com_kunena.category.refused', (int) $category->id);

            if ($refused) {
                $category = clone $category;
                $category->bind((array) $refused, ['id', 'translations']);
            }

            $this->internalAdminCategory = $category;
        }

        return $this->internalAdminCategory;
    }

    /**
     * The translations of the category for the form, by language code: the stored ones, or those of a save which was refused.
     *
     * @return  object[]
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getAdminTranslations(): array
    {
        $category = $this->getAdminCategory();
        $refused  = $category ? $this->getRefused('com_kunena.category.refused', (int) $category->id) : null;

        if (isset($refused->translations)) {
            return array_map(static fn ($row): object => (object) $row, $refused->translations);
        }

        return $category && $category->id ? KunenaCategoryTranslation::getAll((int) $category->id) : [];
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
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function populateState($ordering = null, $direction = null)
    {
        $this->context = 'com_kunena.admin.category';

        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.category';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        $value = Factory::getApplication()->getInput()->getInt('catid');

        // New in the list of the categories gives the ticked category as catid of the layout create: the parent of the new
        // category. It opened the ticked category itself, and the save of the form changed that category.
        if ($layout === 'create') {
            $this->setState('item.parent_id', $value);
            $value = 0;
        }

        $this->setState($this->getName() . '.id', $value);
    }
}
