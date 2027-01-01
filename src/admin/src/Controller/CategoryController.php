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
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Session\Session;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryIcon;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryTranslation;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * Kunena Category Controller
 *
 * @since   Kunena 6.0
 */
class CategoryController extends KunenaController
{
    /**
     * The values of the request which are not saved in the category: nobody can change its id or its statistics.
     *
     * @since  Kunena 8.0
     */
    private const array NOT_BY_FORM = ['option', 'view', 'task', 'catid', 'id', 'id_last_msg', 'numTopics', 'numPosts', 'time_last_msg', 'last_topic_id',
        'last_post_id', 'last_post_time', 'hits', 'checked_out', 'checked_out_time', 'aliases', 'aliasesAll', 'submit'];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $basecategoryurl = null;

    /**
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @throws Exception
     * @since   Kunena 2.0
     *
     * @see     FormController
     */
    public function __construct($config = [])
    {
        parent::__construct($config);

        $this->baseurl         = 'administrator/index.php?option=com_kunena&view=categories';
        $this->basecategoryurl = 'administrator/index.php?option=com_kunena&view=category';
    }

    /**
     * @var    array|null  The values of the form when the category could not be saved with them.
     * @since  Kunena 8.0
     */
    private ?array $refused = null;

    /**
     * Back to the form with the values which were typed, when the category could not be saved with them (an alias which another category has,
     * no title): "Save" went to the list, "Apply" to the form with the stored values, and everything had to be typed again.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function backToRefused(): bool
    {
        $id = $this->keepRefused();

        if ($id === null) {
            return false;
        }

        $this->setRedirect(KunenaRoute::_($this->basecategoryurl . ($id > 0 ? "&layout=edit&catid={$id}" : '&layout=create'), false));

        return true;
    }

    /**
     * Keep the values of a save which was refused for the form, which is shown next.
     *
     * @return  int|null  The id of the category of that form (0: a new one). Null: nothing was refused.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function keepRefused(): ?int
    {
        if ($this->refused === null) {
            return null;
        }

        $this->app->setUserState('com_kunena.category.refused', $this->refused);

        return (int) $this->refused['id'];
    }

    /**
     * Save changes on the category
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function save($key = null, $urlVar = null)
    {
        $this->internalSave();
        $postCatid = $this->input->post->getInt('catid', 0);

        if ($this->app->isClient('administrator') && $this->backToRefused()) {
            return;
        }

        if ($this->app->isClient('administrator')) {
            if ($this->task === 'apply') {
                $this->setRedirect(KunenaRoute::_($this->basecategoryurl . "&layout=edit&catid={$postCatid}", false));
            } else {
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));
            }
        } else {
            $this->setRedirect(KunenaRoute::_($this->basecategoryurl . '&catid=' . $postCatid));
        }
    }

    /**
     * Save the category of the form and give it back (false when nothing was saved), for the form on the site.
     *
     * @return  KunenaCategory|false
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function saveCategory()
    {
        return $this->internalSave();
    }

    /**
     * Has the category topics, also topics which wait or are in the trash (its counter has only the others)?
     *
     * @param   int  $id  The id of the category.
     *
     * @since   Kunena 8.0
     */
    private function hasTopics(int $id): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('category_id') . ' = ' . $id);

        return (bool) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Internal method to save category
     *
     * @return  KunenaCategory|false
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    protected function internalSave()
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');
        KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');
        $me = KunenaUserHelper::getMyself();

        if ($this->app->isClient('site')) {
            KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');
        }

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        $post       = $this->input->post->getArray();

        // getArray() takes each value as the name of its own filter: the name "Array" was no text, "Int" became 0, and the other texts lost
        // all between a "<" and the next ">" ("Prices < 100 euro" was stored as "Prices ro"). The texts with BBCode stay as they were
        // typed, as those of the posts: they are escaped where they are shown.
        $texts = array_fill_keys(['description', 'headerdesc', 'topictemplate'], 'raw') + array_fill_keys(['name', 'alias', 'icon', 'class_sfx'], 'string');

        foreach (array_intersect_key($texts, $post) as $field => $filter) {
            $text = $this->input->post->get($field, '', 'raw');

            if (\is_string($text)) {
                $post[$field] = InputFilter::getInstance()->clean($text, $filter);
            }
        }

        foreach ((array) $this->input->post->get('translations', [], 'raw') as $language => $row) {
            foreach (array_intersect_key($texts, (array) $row) as $field => $filter) {
                $post['translations'][$language][$field] = \is_string($row[$field]) ? InputFilter::getInstance()->clean($row[$field], $filter) : '';
            }
        }

        // The fields of one value are no lists (name[]=x): a list is no name, and it can not be a text of the table.
        foreach (['catid', 'parentid', 'name', 'alias', 'icon', 'description', 'headerdesc', 'class_sfx', 'topictemplate', 'accesstype', 'language', 'iconset'] as $field) {
            if (isset($post[$field]) && \is_array($post[$field])) {
                unset($post[$field]);
            }
        }

        $accesstype = strtr($this->input->getCmd('accesstype', 'joomla.level'), '.', '-');

        if (empty($post['name'])) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORY_MANAGER_PLEASE_SET_A_TITLE'), 'error');

            // Checked in as after every other save, with the check of cancel(): the category stayed locked for the other administrators.
            $edited = KunenaCategoryHelper::get($this->input->post->getInt('catid', 0));

            if ($edited->isAuthorised('admin') && !$edited->isCheckedOut($me->userid)) {
                $edited->checkIn();
            }

            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
            // The groups which may post and reply first: without them the form came back with all the members in both.
            // A category which was deleted meanwhile has no form: the form of a new one.
            $this->refused = [
                'id'     => $edited->exists() ? (int) $edited->id : 0,
                'name'   => '',
                'params' => $this->input->get("params-{$accesstype}", [], 'array') + $this->input->get('params', [], 'array'),
                'access' => $this->input->getInt("access-{$accesstype}", 1),
            ] + array_diff_key($post, array_flip(self::NOT_BY_FORM));

            return false;
        }

        if (($post['task'] ?? '') === 'category.save2copycategory') {
            $post['name']  = $this->app->getUserState('com_kunena.category_title');
            $post['alias'] = $this->app->getUserState('com_kunena.category_alias');
            $post['catid'] = $this->app->getUserState('com_kunena.category_catid');
        }

        $post['params'] = $this->input->get("params-{$accesstype}", [], 'array');
        $post['params'] += $this->input->get("params", [], 'array');
        $success        = false;

        $category = KunenaCategoryHelper::get(\intval($post['catid'] ?? 0));
        $parent   = KunenaCategoryHelper::get(\intval($post['parentid'] ?? 0));

        // The moderator groups are a list of group ids. A form without them (the frontend manage form) keeps those of the category.
        if (\array_key_exists('moderatorGroups', $post['params'])) {
            $groups = array_filter((array) $post['params']['moderatorGroups'], static fn ($id): bool => \is_scalar($id) && ctype_digit((string) $id));

            $post['params']['moderatorGroups'] = array_values(array_unique(array_filter(array_map(intval(...), $groups))));
        } elseif ($category->exists() && $category->params->get('moderatorGroups') !== null) {
            $post['params']['moderatorGroups'] = $category->params->get('moderatorGroups');
        }

        // The plugin of the access type is switched off: its fields are not in the form. Its settings (who may post and reply) stay, they were
        // gone when the plugin was switched on again.
        // "Save as Copy" takes them from the category which is copied: the copy was open to all the members.
        $source = $category;

        if (($post['task'] ?? '') === 'category.save2copycategory') {
            $source = KunenaCategoryHelper::get($this->input->getInt('catid', 0));
            $source = $source->exists() && $source->isAuthorised('admin') ? $source : $category;
        }

        $ofPlugin = $source->exists() && strtr((string) $source->accesstype, '.', '-') === $accesstype
            && !\in_array($source->accesstype, ['joomla.level', 'joomla.group'], true);

        if ($ofPlugin && !$this->input->exists("params-{$accesstype}")) {
            $post['params'] += $source->params->toArray();
        }

        // A request without an access level keeps the level of the category (a new category is for everybody). The field "access" is the hidden list of
        // the access levels of Joomla, which every form has: for a category of a plugin which is switched off it was saved as the rank who may read (the
        // first one), and the category was open to all the members when the plugin was switched on again.
        $access         = $source->exists() ? (int) $source->access : 1;
        $post['access'] = $this->input->getInt("access-{$accesstype}", $ofPlugin ? $access : $this->input->getInt('access', $access));

        unset($post['params-joomla-level'], $post['params-joomla-group']);

        // The translations of the name and the descriptions are saved after the category, they are no property of it.
        $translations = (array) ($post['translations'] ?? []);
        unset($post['translations']);

        // The language is "all" or a content language of Joomla.
        if (isset($post['language']) && !\in_array($post['language'], array_merge([KunenaMultilanguage::ALL], array_keys(KunenaMultilanguage::getLanguages())), true)) {
            $post['language'] = KunenaMultilanguage::ALL;
        }

        // Access plugins post their options as access-<type> and params-<type>, they are not category properties
        foreach (array_keys($post) as $key) {
            if (preg_match('/^(access|params)-/', (string) $key)) {
                unset($post[$key]);
            }
        }

        // The category of the form was deleted meanwhile (in another tab, or by another administrator): the save made an empty category with its id, and
        // said that it was saved. What was typed goes into the form of a new one.
        if (!$category->exists() && (int) ($post['catid'] ?? 0) > 0) {
            $this->refused = ['id' => 0, 'translations' => $translations] + array_diff_key($post, array_flip(self::NOT_BY_FORM));
            $this->app->enqueueMessage(
                Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', (int) $post['catid'], Text::sprintf('COM_KUNENA_A_CATEGORY_DELETED', $this->escape((string) $post['name']))),
                'error',
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        if ($category->exists() && !$category->isAuthorised('admin')) {
            // Category exists and user is not admin in category
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)), 'error');
        } elseif (!$category->exists() && !$me->isAdmin($parent)) {
            // Category doesn't exist and user is not admin in parent, parentid=0 needs global admin rights
            // The top level has no name.
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape((string) ($parent->name ?: Text::_('COM_KUNENA_TOPLEVEL')))), 'error');
        } elseif (!$category->isCheckedOut($me->userid)) {
            $ignore = self::NOT_BY_FORM;

            // User needs to be admin in parent (both new and old) in order to move category, parentid=0 needs global admin rights
            if (!$me->isAdmin($parent) || ($category->exists() && !$me->isAdmin($category->getParent()))) {
                $ignore            = array_merge($ignore, ['parentid', 'ordering']);
                $post['parentid']  = $category->parentid;

                // The move is refused: the category keeps its parent, and the access is not taken from the refused one.
                $parent = $category->getParent();
            }

            // Only global admin can change access control and class_sfx (others are inherited from parent)
            if (!$me->isAdmin()) {
                $access = ['accesstype', 'access', 'pubAccess', 'pubRecurse', 'adminAccess', 'adminRecurse', 'channels', 'class_sfx', 'params'];

                $data = [
                    'accesstype'   => $parent->accesstype,
                    'access'       => $parent->access,
                    'pubAccess'    => $parent->pubAccess,
                    'pubRecurse'   => $parent->pubRecurse,
                    'adminAccess'  => $parent->adminAccess,
                    'adminRecurse' => $parent->adminRecurse,
                    'channels'     => $parent->channels,
                    'class_sfx'    => $parent->class_sfx,
                    'params'       => $parent->params,
                ];

                if (!$category->exists() || $parent->id != $category->parentid) {
                    // If category didn't exist or is moved, copy access and class_sfx from parent
                    $category->bind($data, $access, true);
                }

                $ignore = array_merge($ignore, $access);
            }

            if (!isset($post['iconset'])) {
                $post['iconset'] = 'default';
            }

            $oldParent = (int) $category->parentid;

            // A category with topics does not become a section, which shows no topics: nobody could read them any more, and the repair of
            // the diagnostics ("Topics in a section") deletes them. It keeps its parent, the other fields are saved.
            if (
                $category->exists() && $oldParent && isset($post['parentid']) && !(int) $post['parentid'] && !\in_array('parentid', $ignore, true)
                && $this->hasTopics((int) $category->id)
            ) {
                KunenaFactory::loadLanguage('com_kunena.views', 'admin');
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_CATMERGE_SECTIONS'), 'warning');
                $ignore[] = 'parentid';
            }

            $oldLanguage = (string) $category->language;
            $category->bind($post, $ignore);

            // A new category, or one moved to another parent, goes after the categories of its parent: a moved one kept its place
            // among its old siblings, the same number as one of its new siblings, and the order of the two was left to the database.
            if (!$category->exists() || (int) $category->parentid !== $oldParent) {
                $category->ordering = 99999;
            }

            try {
                $success = $category->save();

                if ($success && $category->exists()) {
                    $this->moveTopicsToLanguage((int) $category->id, $oldLanguage, (string) $category->language);
                }

                if ($success && $category->exists() && $translations) {
                    KunenaCategoryTranslation::save((int) $category->id, $translations, array_keys(KunenaMultilanguage::getLanguages()));
                }

                // The own icon image of the category: a new image, or the removal of the image.
                if ($success && $category->exists()) {
                    try {
                        // "Save as Copy": the form is the one of another category.
                        $original = $this->input->post->getInt('catid', 0);

                        if ($original && $original !== (int) $category->id) {
                            KunenaCategoryIcon::copy($original, (int) $category->id);
                        }

                        if ($this->input->post->getInt('icon_image_remove', 0)) {
                            KunenaCategoryIcon::delete((int) $category->id);
                        }

                        $iconFile = $this->input->files->get('icon_image', [], 'raw');

                        if (\is_array($iconFile) && $iconFile !== []) {
                            KunenaCategoryIcon::save((int) $category->id, $iconFile);
                        }
                    } catch (RuntimeException $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'warning');
                    }
                }
            } catch (Exception $e) {
                // Not only a KunenaException: the table refuses a parent which is the category itself or one of its children, and a
                // name of spaces, with a RuntimeException. That one left the save before the check-in of the category.
                if (!empty($e->getMessage())) {
                    $this->app->enqueueMessage(
                        Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', $category->id, $e->getMessage()),
                        'error',
                    );
                } else {
                    $this->app->enqueueMessage(
                        Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED_WITH_NO_ERROR_REPORTED', $category->id),
                        'error',
                    );
                }
            }

            if (!$success) {
                $this->refused = ['id' => max(0, $this->input->post->getInt('catid', 0)), 'translations' => $translations] + array_diff_key($post, array_flip($ignore));
            }

            // The old aliases which the administrator unticked are removed (deleteAlias() keeps the alias of the category). The
            // ticked ones were read with getArray(['aliases' => []]), which gives an empty list: no alias was ever removed.
            if ($success) {
                $removed = self::removedAliases(
                    (string) $this->input->post->getString('aliases_all', ''),
                    $this->input->post->get('aliases', [], 'array'),
                );

                foreach ($removed as $alias) {
                    $category->deleteAlias($alias);
                }
            }

            // The readable categories are made again by the save of the category (KunenaAccess::clearCache()).
            $category->checkIn();
        } else {
            // Category was checked out by someone else. The form opens again with what was typed: it opened without a word about the other
            // administrator, and everything was lost.
            $this->refused = ['id' => (int) $category->id, 'translations' => $translations] + array_diff_key($post, array_flip(self::NOT_BY_FORM));
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');
        }

        if ($success) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_SAVED', $this->escape($category->name)), 'success');
        }

        if (!empty($post['rmmod'])) {
            foreach ((array) $post['rmmod'] as $userid => $value) {
                $user = KunenaFactory::getUser($userid);

                if ($category->isAuthorised('admin') && $category->removeModerator($user)) {
                    $this->app->enqueueMessage(
                        Text::sprintf(
                            'COM_KUNENA_VIEW_CATEGORY_EDIT_MODERATOR_REMOVED',
                            $this->escape($user->getName('', false)),
                            $this->escape($category->name),
                        ),
                        'success',
                    );
                }
            }
        }

        return $category;
    }

    /**
     * The aliases of the list of the form which are no longer ticked.
     *
     * @param   string  $all     The aliases of the list, separated by commas (the field aliases_all).
     * @param   mixed   $ticked  The ticked aliases (the field aliases[]).
     *
     * @return  string[]
     *
     * @since   Kunena 8.0
     */
    protected static function removedAliases(string $all, mixed $ticked): array
    {
        if ($all === '') {
            return [];
        }

        $ticked = array_filter((array) $ticked, is_string(...));

        return array_values(array_diff(array_filter(explode(',', $all), strlen(...)), $ticked));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function apply(): void
    {
        $category = $this->internalSave();

        if ($this->backToRefused()) {
            return;
        }

        // Nothing was saved (the token is not right, for example): back to the form, of the same category. It was the form of a new one after
        // an empty title, and the next save made a second category.
        if (!$category instanceof KunenaCategory) {
            $catid = $this->input->post->getInt('catid', 0);
            $this->setRedirect(KunenaRoute::_($this->basecategoryurl . ($catid > 0 ? "&layout=edit&catid={$catid}" : '&layout=create'), false));

            return;
        }

        if ($category->exists()) {
            $this->setRedirect(KunenaRoute::_($this->basecategoryurl . "&layout=edit&catid={$category->id}", false));
        } else {
            $this->setRedirect(KunenaRoute::_($this->basecategoryurl . "&layout=create", false));
        }
    }

    /**
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function cancel($key = null, $urlVar = null)
    {
        $postCatid = $this->input->post->getInt('catid', 0);
        $category  = KunenaCategoryHelper::get($postCatid);

        // The form is left in every case; the category is checked in for an admin of it only, with the token of the form, and not
        // when another admin edits it (as categories.cancel): any request checked in any category, also one opened by another.
        if (Session::checkToken('post') && $category->isAuthorised('admin') && !$category->isCheckedOut($this->me->userid)) {
            $category->checkIn();
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to save a category like a copy of existing one.
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function save2copycategory(): void
    {
        $postCatid = $this->input->post->getInt('catid', 0);
        $postAlias = $this->input->post->get('alias', '', 'raw');
        $postName  = $this->input->post->get('name', '', 'raw');

        [$title, $alias] = $this->internalGenerateNewTitle($postCatid, $postAlias, $postName);

        $this->app->setUserState('com_kunena.category_title', $title);
        $this->app->setUserState('com_kunena.category_alias', $alias);
        $this->app->setUserState('com_kunena.category_catid', 0);

        $this->internalSave();

        // The category which was edited is checked in, as by "Save" and "Close" (as cancel() does it): the copy was checked in, and the
        // category stayed checked out by the admin, so the other admins could not save, publish or order it.
        $original = KunenaCategoryHelper::get($postCatid);

        if ($postCatid && Session::checkToken('post') && $original->isAuthorised('admin') && !$original->isCheckedOut($this->me->userid)) {
            $original->checkIn();
        }

        // Back to the form of the category with what was typed, as the other saves, with the name and the alias of before: the next "Save" gave
        // the category those of the copy. It went to the list, and everything was lost.
        if ($this->refused !== null) {
            $this->refused['name']  = $this->input->post->getString('name', '');
            $this->refused['alias'] = $this->input->post->getString('alias', '');
        }

        if ($this->backToRefused()) {
            return;
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to change the title & alias.
     *
     * @param   integer  $categoryId  The id of the category.
     * @param   string   $alias       The alias.
     * @param   string   $name        The name.
     *
     * @return  array  Contains the modified title and alias.
     *
     * @throws Exception
     * @since   Kunena 2.0.0-BETA2
     */
    protected function internalGenerateNewTitle(int $categoryId, string $alias, string $name): array
    {
        // The alias of the copy must be free, not only different from the alias of the category which is copied: a second copy got
        // the alias of the first copy (general-2), which the save of the copy refuses.
        while (KunenaCategoryHelper::getAlias($categoryId, $alias) || ($alias !== '' && KunenaRoute::resolveAlias($alias))) {
            $name = StringHelper::increment($name);
            // With room for the number: the save cuts an alias at 175 characters, which took the number off again, and no copy could be made.
            $alias = StringHelper::increment(mb_strlen($alias) > 170 ? rtrim(mb_substr($alias, 0, 170), '-') : $alias, 'dash');
        }

        return [$name, $alias];
    }

    /**
     * Save2new
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function save2newcategory(): void
    {
        $this->internalSave();

        if (!$this->backToRefused()) {
            $this->setRedirect(KunenaRoute::_($this->basecategoryurl . "&layout=create", false));
        }
    }

    /**
     * Method to checkin
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0.0
     */
    public function checkin()
    {
        // The lock of a checked-out category in the list of the categories. This was an empty task which only went back to the
        // list: the category stayed checked out. The rule of the lock in the list: the user who checked the category out, or
        // who may check in everything (com_checkin); and the user has to be administrator of the category.
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return;
        }

        $cid = ArrayHelper::toInteger($this->input->get('cid', [], 'array'));

        if (!$cid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');

            return;
        }

        $identity = $this->app->getIdentity();
        $count    = 0;

        foreach (KunenaCategoryHelper::getCategories($cid, false, 'none') as $category) {
            if (!$category->checked_out) {
                continue;
            }

            if (!$category->isAuthorised('admin')) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)), 'error');

                continue;
            }

            if ((int) $category->checked_out !== (int) $identity->id && !$identity->authorise('core.admin', 'com_checkin')) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)), 'notice');

                continue;
            }

            if ($category->checkIn()) {
                $count++;
            }
        }

        if ($count) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORIES_CHECKED_IN', $count), 'success');
        }
    }

    /**
     * Publish category item
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function publish(): void
    {
        $cid = $this->app->getInput()->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'published', 1);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Unpublish category item
     *
     * @throws  Exception
     * @since   Kunena 2.0.0-BETA2
     */
    public function unpublish(): void
    {
        $cid = $this->app->getInput()->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid);

        $this->setVariable($cid, 'published', 0);
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * @param   array   $cid       id
     * @param   string  $variable  variable
     * @param   string  $value     value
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

        if ($cid === []) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_NO_CATEGORIES_SELECTED'), 'notice');

            return;
        }

        $count = 0;
        $name  = null;

        $categories = KunenaCategoryHelper::getCategories($cid);

        foreach ($categories as $category) {
            // A property of the category (it has no get() and set(): the task stopped with "Call to undefined method").
            if ($category->{$variable} == $value) {
                continue;
            }

            if (!$category->isAuthorised('admin')) {
                $this->app->enqueueMessage(
                    Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', $this->escape($category->name)),
                    'notice',
                );
            } elseif (!$category->isCheckedOut($this->me->userid)) {
                $category->{$variable} = $value;

                try {
                    $category->save();
                } catch (Exception $e) {
                    $this->app->enqueueMessage(
                        Text::sprintf('COM_KUNENA_A_CATEGORY_SAVE_FAILED', $category->id, $this->escape($e->getMessage())),
                        'error',
                    );

                    continue;
                }

                $count++;
                $name = $category->name;
            } else {
                $this->app->enqueueMessage(
                    Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', $this->escape($category->name)),
                    'notice',
                );
            }
        }

        if ($count === 1 && $name) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_SAVED', $this->escape($name)), 'success');
        }

        if ($count > 1) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORIES_SAVED', $count), 'success');
        }
    }

    /**
     * Check if the alias given is already in use in the categories
     *
     * @since   Kunena 6.0
     */
    public function chkAliases(): void
    {
        $alias = $this->app->getInput()->get('alias', null, 'string');
        $catid = $this->app->getInput()->getInt('catid', 0);

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__kunena_categories'))
            ->where('alias = ' . $db->quote($alias));

        // The category which is being edited may keep its own alias.
        if ($catid > 0) {
            $query->where($db->quoteName('id') . ' <> ' . $catid);
        }

        $db->setQuery($query);
        $result = (int) $db->loadResult();

        // Also the check of the save (KunenaCategory::checkAlias()), on the alias as the save makes it: the names of the views
        // and the layouts are reserved, and an old alias of another category is taken. Only the column was looked at, so the
        // form said "free" and the save refused the alias.
        $safe = KunenaRoute::stringURLSafe((string) $alias);

        if (!$result && $safe !== '' && KunenaCategoryHelper::get($catid)->checkAlias($safe) === false) {
            $result = 1;
        }

        if ($result) {
            $response['msg'] = 0;
        } else {
            $response['msg'] = 1;
        }

        echo json_encode($response);

        jexit();
    }

    /**
     * The topics of a category of one language have that language: with another language of the category they were in no list any more.
     *
     * @since   Kunena 8.0
     */
    private function moveTopicsToLanguage(int $category, string $old, string $new): void
    {
        if ($old === $new || \in_array($new, ['', KunenaMultilanguage::ALL], true)) {
            return;
        }

        // Every language: the category can have been for all languages in between. Not the links to topics which were moved out of the
        // category: those topics keep their language.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_topics'))
            ->set($db->quoteName('language') . ' = :new')
            ->where($db->quoteName('category_id') . ' = :category')
            ->whereNotIn($db->quoteName('language'), ['', KunenaMultilanguage::ALL], ParameterType::STRING)
            ->where($db->quoteName('moved_id') . ' = 0')
            ->bind(':new', $new)
            ->bind(':category', $category, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        // The links in other categories which lead to these topics.
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_topics', 'l'))
            ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('l.moved_id'))
            ->set($db->quoteName('l.language') . ' = ' . $db->quoteName('t.language'))
            ->where($db->quoteName('t.category_id') . ' = :category')
            ->where($db->quoteName('t.language') . ' = :new')
            ->bind(':new', $new)
            ->bind(':category', $category, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }
}
