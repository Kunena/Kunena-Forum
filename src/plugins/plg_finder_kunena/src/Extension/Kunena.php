<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Finder
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Finder\Kunena\Extension;

defined('_JEXEC') or die('');

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder\AfterDeleteEvent;
use Joomla\CMS\Event\Finder\AfterSaveEvent;
use Joomla\CMS\Event\Finder\BeforeSaveEvent;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\QueryInterface;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Access\KunenaFinderAccess;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tables\TableKunenaCategories;
use Kunena\Forum\Libraries\Tables\TableKunenaMessages;
use Kunena\Forum\Libraries\Tables\TableKunenaTopics;
use Kunena\Forum\Libraries\Html\KunenaParser;

/**
 * Finder adapter for com_kunena.
 *
 * @since Kunena
 */
final class Kunena extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The plugin identifier.
     *
     * @var    string
     * @since  2.5
     */
    protected $context = 'Kunena';

    /**
     * The extension name.
     *
     * @var    string
     * @since  2.5
     */
    protected $extension = 'com_kunena';

    /**
     * The sublayout to use when rendering the results.
     *
     * @var    string
     * @since  2.5
     */
    protected $layout = 'topic';

    /**
     * The mime type of the content the adapter indexes.
     *
     * @var    string
     * @since  2.5
     */
    protected $mime = 'txt';

    /**
     * The type of content that the adapter indexes.
     *
     * @var    string
     * @since  2.5
     */
    protected $type_title = 'Forum Post';

    /**
     * The field the published state is stored in.
     *
     * @var    string
     * @since  2.5
     */
    protected $state_field = 'published';

    /**
     * What the index took from the categories which are being saved, before the save: id => categoryIndexState().
     *
     * @var    array
     * @since  7.1.5
     */
    protected $oldCategories = [];

    /**
     * The topics which are being saved, before the save: id => [category, hold, moved_id].
     *
     * @var    array
     * @since  7.1.5
     */
    protected $oldTopics = [];

    /**
     * The view levels of the site: id => groups (read when the first message is indexed).
     *
     * @var    ?array
     * @since  7.1.0
     */
    protected $viewLevels = \null;

    /**
     * The user groups of the site: 'parents' (id => id of the parent) and 'always' (the groups of the administrators).
     *
     * @var    ?array
     * @since  7.1.4
     */
    protected $userGroups = \null;

    /**
     * The table name.
     *
     * @var string
     * @since  2.5
     */
    protected $table = '#__kunena_messages';

    /**
     * Load the language file on instantiation.
     *
     * @var    boolean
     * @since  3.1
     */
    protected $autoloadLanguage = true;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   5.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return \array_merge(parent::getSubscribedEvents(), [
            'onFinderBeforeSave'   => 'onFinderBeforeSave',
            'onFinderAfterSave'    => 'onFinderAfterSave',
            'onFinderBeforeDelete' => 'onFinderBeforeDelete',
            'onFinderAfterDelete'  => 'onFinderAfterDelete',
            'onBuildIndex'         => 'onBuildIndex',
        ]);
    }
    
    /**
     * Inject the indexer used by the Smart Search debug view.
     *
     * Joomla normally aliases Adapter to DebugAdapter for this request.
     * This explicit method also supports plugins whose Adapter parent class
     * was loaded before that alias could be established.
     *
     * @param   Indexer  $indexer  Debug indexer instance.
     *
     * @return  void
     *
     * @since   Kunena 7.0.12
     */
    public function setIndexer(Indexer $indexer): void
    {
        $this->indexer = $indexer;
    }
    
    /**
     * Build one Finder result for the Smart Search debug view.
     *
     * @param   mixed  $id  Kunena message ID.
     *
     * @return  void
     *
     * @since   Kunena 7.0.12
     */
    public function debug($id): void
    {
        $this->setup();
        $this->index($this->getItem((int) $id));
    }

    /**
     * Method to reindex the link information for an item that has been saved.
     * This event is fired before the data is actually saved so we are going
     * to queue the item to be indexed later.
     *
     * @param   BeforeSaveEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    public function onFinderBeforeSave(BeforeSaveEvent $event): void
    {
        $row = $event->getItem();

        if ($event->getIsNew() || !$row->id) {
            return;
        }

        // What the index takes from a category, before the change.
        if ($row instanceof TableKunenaCategories) {
            $old = clone $row;
            $old->load();
            $this->oldCategories[(int) $row->id] = $this->categoryIndexState($old);
        }

        // The category and the state of a topic before the change: a topic is moved, deleted, restored or approved with its messages
        // changed in the database directly (KunenaTopic::move(), publish()), they are not saved one by one.
        if ($row instanceof TableKunenaTopics) {
            $old = clone $row;
            $old->load();
            $this->oldTopics[(int) $row->id] = [(int) $old->category_id, (int) $old->hold, (int) $old->moved_id];
        }
    }

    /**
     * Method to determine if the access level of an item changed.
     *
     * @param   AfterSaveEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     * @throws  null
     */
    public function onFinderAfterSave(AfterSaveEvent $event): void
    {
        $row = $event->getItem();

        // The messages of a category are indexed again when what the index takes from the category changed: its access or its state.
        // Only a change of the access did it: the posts of a category which was unpublished stayed in the results of the search.
        if (($row instanceof TableKunenaCategories) && isset($this->oldCategories[(int) $row->id])) {
            $old = $this->oldCategories[(int) $row->id];
            unset($this->oldCategories[(int) $row->id]);

            if ($old !== $this->categoryIndexState($row)) {
                // First all of them out of the search, then each one back: the page of a large category can end (its time, its memory)
                // before the last message, which was found with its old access until the next full index.
                // The categories in it too when its state or its parent changed: they are hidden and shown with it.
                $tree   = \array_slice($old, -2) !== \array_slice($this->categoryIndexState($row), -2);
                $catids = $tree ? $this->getCategoryTree((int) $row->id) : [(int) $row->id];

                foreach ($catids as $catid) {
                    $this->hideMessagesOfCategory($catid);
                }

                foreach ($catids as $catid) {
                    foreach ($this->getMessageIds('catid', $catid) as $number => $id) {
                        $this->reindex($id);

                        // The messages are not kept: a large category used all the memory of the page.
                        if ($number % 500 === 499) {
                            KunenaMessageHelper::cleanup();
                        }
                    }
                }
            }
        }

        // A topic which moved to another category or was deleted, restored or approved: its messages kept their old access and state,
        // so the posts of a deleted topic, or of one moved into a closed category, stayed in the results of the search.
        if (($row instanceof TableKunenaTopics) && isset($this->oldTopics[(int) $row->id])) {
            [$oldCategory, $oldHold, $oldMoved] = $this->oldTopics[(int) $row->id];
            unset($this->oldTopics[(int) $row->id]);

            $topicIds = [];

            if ($oldCategory !== (int) $row->category_id || $oldHold !== (int) $row->hold) {
                $topicIds[] = (int) $row->id;
            }

            // A topic which became the shadow of another one (a move with a shadow, a merge): its messages are in that topic now.
            if ((int) $row->moved_id > 0 && $oldMoved !== (int) $row->moved_id) {
                $topicIds[] = (int) $row->moved_id;
            }

            foreach ($topicIds as $topicId) {
                foreach ($this->getMessageIds('thread', $topicId) as $id) {
                    // The message as it is in the database now (an object of this request has the category and state before).
                    KunenaMessageHelper::get($id, true);
                    $this->reindex($id);
                }
            }
        }

        // We only want to handle Kunena messages in here
        if ($row instanceof TableKunenaMessages) {
            // Reindex the item.
            $this->reindex($row->id);
        }
    }

    /**
     * Method to remove the link information for items that have been deleted.
     * Since Messages are getting deleted in process of deleting categories or messages, we
     * delete the finderresults before those objects are deleted.
     *
     * @param   KunenaBeforeDeleteEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     * @throws  null
     */
    public function onFinderBeforeDelete(KunenaBeforeDeleteEvent $event): void
    {
        $table = $event->getItem();

        // All the messages, not only those which the user who deletes them may read.
        if ($table instanceof TableKunenaCategories) {
            $ids = $this->getMessageIds('catid', (int) $table->id);
        } elseif ($table instanceof TableKunenaTopics) {
            $ids = $this->getMessageIds('thread', (int) $table->id);
        } else {
            return;
        }

        foreach ($ids as $id) {
            $this->remove($id);
        }
    }

    /**
     * Method to remove the link information for items that have been deleted.
     *
     * @param   AfterDeleteEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    public function onFinderAfterDelete(AfterDeleteEvent $event): void
    {
        $table = $event->getItem();

        // Not for an entry which is deleted in the list of Smart Search: it is gone already, and its id is no id of a message (the
        // message with the same number would leave the search).
        if ($table instanceof TableKunenaMessages) {
            $this->remove($table->id);
        }
    }

    /**
     * Method to index a batch of content items. This method can be called by
     * the indexer many times throughout the indexing process depending on how
     * much content is available for indexing. It is important to track the
     * progress correctly so we can display it to the user.
     *
     * @return   boolean  True on success.
     *
     * @since   2.5
     * @throws  \Exception on error.
     * @throws  null
     */
    public function onBuildIndex(): bool
    {
        Log::add('FinderIndexerAdapter::onBuildIndex', Log::INFO);

        // Get the indexer and adapter state.
        $iState = Indexer::getState();
        $aState = $iState->pluginState[$this->context];

        // Check the progress of the indexer and the adapter.
        if ($iState->batchOffset == $iState->batchSize || $aState['offset'] == $aState['total']) {
            return true;
        }

        // Get the batch offset and size.
        $offset = (int) $aState['offset'];
        $limit  = (int) ($iState->batchSize - $iState->batchOffset);
        
        // The adapter state offset counts indexed items (like core adapters), while
        // the item query walks message ids. Track the id cursor separately so the
        // progress accounting adds up even when message ids have gaps.
        $lastId = (int) ($aState['last_id'] ?? 0);
        
        // Capture any stray output/warnings so they get logged instead of bubbling
        // up to com_finder, which treats any output as a plugin failure.
        ob_start();

        // Get the content items to index.
        try {
            $items = $this->getItems($lastId, $limit);
        } catch (\Throwable $e) {
            ob_end_clean();
            Log::add("Finder Kunena plugin: getItems({$lastId}, {$limit}) threw " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), Log::ERROR);
            throw $e;
        };

        foreach ($items as $item) {
            ob_start();
            
            try {
                $this->index($item);
            } catch (\Throwable $e) {
                ob_end_clean();
                Log::add("Finder Kunena plugin: index of message {$item->id} threw " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), Log::ERROR);
                throw $e;
            }
            
            $stray = trim(ob_get_clean());
            
            if ($stray !== '') {
                Log::add("Finder Kunena plugin: getItems({$lastId}, {$limit}) produced output: " . substr($stray, 0, 3000), Log::ERROR);
            }

            // Adjust the offsets.
            $offset++;
            $iState->batchOffset++;
            $iState->totalItems--;
        }

        // If the query returned fewer items than requested, all messages are indexed.
        // Settle any difference between the counted total and the items actually
        // delivered (e.g. messages deleted while indexing was running).
        if (\count($items) < $limit) {
            $iState->totalItems -= max(0, (int) $aState['total'] - $offset);
            $offset             = (int) $aState['total'];
        }

        // Update the indexer state.
        $aState['offset']                    = $offset;
        $aState['last_id']                   = $lastId;
        $iState->pluginState[$this->context] = $aState;
        Indexer::setState($iState);

        unset($items, $item);
        
        return \true;
    }

    /**
     * Method to index an item. The item must be a FinderIndexerResult object.
     *
     * @param   Result  $item  The item to index as an FinderIndexerResult object.
     *
     * @return  void
     *
     * @since   Kunena
     * @throws  \Exception on database error.
     */
    protected function index(Result $item): void
    {
        // Check if the extension is enabled
        if (ComponentHelper::isEnabled($this->extension) == \false) {
            return;
        }

        // Add the meta-data processing instructions.
        $item->addInstruction(Indexer::META_CONTEXT, 'author');

        // Add the type taxonomy data.
        $item->addTaxonomy('Type', 'Forum Post');

        // Add the author taxonomy data.
        if (!empty($item->author)) {
            $item->addTaxonomy('Author', $item->author);
        }

        // Add the category taxonomy data.
        // $item->addTaxonomy('Category', $item->category, $item->cat_state, $item->cat_access);

        // Add the language taxonomy data.
        $item->addTaxonomy('Language', $item->language);

        // Get content extras.
        Helper::getContentExtras($item);

        // Index the item.
        $this->indexer->index($item);
    }

    /**
     * Method to setup the indexer to be run.
     *
     * @return   boolean  True on success.
     *
     * @since   2.5
     * @throws  \Exception
     */
    protected function setup(): bool
    {
        // Initialize CLI
        $api = JPATH_ADMINISTRATOR . '/components/com_kunena/api/api.php';

        if (\is_file($api)) {
            require_once $api;
        }

        // Check if Kunena has been installed.
        if (!\class_exists('Kunena\Forum\Libraries\Forum\KunenaForum') || !KunenaForum::isCompatible('7.1') || !KunenaForum::installed()) {
            return \false;
        }

        KunenaForum::setup();

        return \true;
    }

    /**
     * Method to get the number of content items available to index.
     *
     * @return   integer  The number of content items available to index.
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    protected function getContentCount(): int
    {
        Log::add('FinderIndexerAdapter::getContentCount', Log::INFO);

        // Get the list query.
        $sql = $this->db->createQuery();
        $sql->select('COUNT(*)')->from('#__kunena_messages');

        // Get the total number of content items to index.
        $this->db->setQuery($sql);

        try {
            $return = (int) $this->db->loadResult();
        } catch (\Exception $e) {
            KunenaError::displayDatabaseError($e);
        }

        return (int) $return;
    }

    /**
     * Method to get a content item to index.
     *
     * @param   integer  $id  The id of the content item.
     *
     * @return  Result  A FinderIndexerResult object.
     *
     * @since   2.5
     * @throws  \Exception on database error.
     * @throws  null
     */
    protected function getItem($id): Result
    {
        Log::add('FinderIndexerAdapter::getItem', Log::INFO);

        $message = KunenaMessageHelper::get($id);

        // Convert the item to a result object.
        $item = $this->createIndexerResult($message);
        unset($message);

        // Why should we cleanup here? Maybe we need the instances later on?!
        // \Kunena\Forum\Libraries\Forum\Message\Helper::cleanup();

        return $item;
    }

    /**
     * Method to get a list of content items to index.
     *
     * @param   integer         $offset  The list offset.
     * @param   integer         $limit   The list limit.
     * @param   QueryInterface  $sql     A QueryInterface object. [optional]
     *
     * @return  array  An array of Result objects.
     *
     * @since   2.5
     * @throws  null
     * @throws  \Exception on database error.
     */
    protected function getItems($offset, $limit, $sql = \null): array
    {
        Log::add("FinderIndexerAdapter::getItems({$offset}, {$limit})", Log::INFO);

        // Get the list query.
        $sql = $this->db->createQuery();
        $sql->select('id')->from('#__kunena_messages')->setLimit($limit, $offset);

        // Get the content items to index.
        $this->db->setQuery($sql);

        try {
            $ids = $this->db->loadColumn();
        } catch (\Exception $e) {
            KunenaError::displayDatabaseError($e);
        }

        // Convert the items to result objects.
        $messages = KunenaMessageHelper::getMessages($ids, 'none');
        $items    = [];

        foreach ($messages as &$message) {
            $items[] = $this->createIndexerResult($message);
        }

        KunenaMessageHelper::cleanup();
        KunenaRoute::cleanup();

        return $items;
    }

    /**
     * Method to create the results with Joomla! indexer
     *
     * @param   KunenaMessage $message  The KunenaMessage object
     *
     * @return  Result
     * @since   Kunena
     * @throws  \Exception
     * @throws  null
     */
    protected function createIndexerResult($message): Result
    {
        // Convert the item to a result object.
        $item        = new Result();
        $item->id    = $message->id;
        $item->catid = $message->catid;

        // Set title context.
        // Replies within a thread do not have their own subject (only the
        // original post in the thread has one) — if the subject is empty, we use the subject of the entire
        // discussion (thread) so that the indexed record always has a title.
        $subject = $message->subject;

        if ($subject === \null || \trim((string) $subject) === '') {
            $subject = $this->getThreadSubject($message->thread);
        }

        // The title as text: the results of Smart Search print it as HTML, and a subject with a tag ran as script there.
        $item->title = htmlspecialchars((string) $subject, ENT_QUOTES, 'UTF-8');

        // Build the necessary url, route, path and alias information.
        // The url is the key of the item in the index: the one of the adapter, which remove() looks for. It was the address of the page of
        // the message, so a deleted message was never found and stayed in the search with its text.
        $itemid      = KunenaRoute::fixMissingItemID();
        $item->url   = $this->getUrl($message->id, $this->extension, $this->layout);
        // Not routed here: made from the console (the indexer of the scheduler) an address starts with the placeholder of the console for the
        // root of the site. The results of the search route it. With its layout: else the one of the menu item (the index) is taken, a 404.
        $item->route = 'index.php?option=com_kunena&view=topic&catid=' . (int) $message->catid . '&id=' . (int) $message->thread
            . '&mesid=' . (int) $message->id . '&layout=default' . ($itemid ? '&Itemid=' . (int) $itemid : '');
        $item->alias = KunenaRoute::stringURLSafe($subject);

        // Set body context.
        $item->body    = KunenaParser::stripBBCode($message->message);
        $item->summary = $item->body;

        // Set other information.
        $item->published = \intval($message->hold == 0);
        // The indexer of Joomla stores only the state (not the published value of the result), and the search shows the items of state 1: a
        // message which was deleted or waits for approval was in the results.
        $item->state     = \intval($message->hold == 0 && self::isCategoryVisible($message->getCategory()));
        $item->language  = '*';

        // TODO: add access control
        $item->access = $this->getAccessLevel($item->catid);

        // A forum for its registered users only: not with a level which the guests have. After the setting is changed the index is
        // built again.
        // The same for a reply when the replies are hidden from the guests (the teaser): the topic, the feeds and the search of the
        // forum hide it, Smart Search showed it with its whole text at the level of the category.
        $reply = (int) $message->id !== (int) $message->getTopic()->first_post_id;

        if (self::forRegisteredOnly() || ($reply && self::hidesReplies())) {
            $item->access = KunenaFinderAccess::withoutGuests(
                (int) $item->access,
                (array) $this->viewLevels,
                (array) ($this->userGroups['parents'] ?? []),
                (int) ComponentHelper::getParams('com_users')->get('guest_usergroup', 1)
            );
        }

        // Set the item type.
        $item->type_id = $this->type_id;

        // Set the mime type.
        $item->mime = $this->mime;

        // Set the item layout.
        $item->layout = $this->layout;

        return $item;
    }

    /**
     * Method to retrieve the subject of the head message of a thread.
     * Used as a fallback when a reply message has no own subject.
     *
     * @param   int  $threadId  The id of the thread (head message id).
     *
     * @return  string
     * @since   Kunena
     */
    protected function getThreadSubject($threadId): string
    {
        static $cache = [];

        $threadId = (int) $threadId;

        if (\array_key_exists($threadId, $cache)) {
            return $cache[$threadId];
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery();
        $query->select('subject')
            ->from('#__kunena_messages')
            ->where('id = ' . $threadId);
        $db->setQuery($query);

        try {
            $subject = (string) $db->loadResult();
        } catch (\Exception $e) {
            $subject = '';
        }

        $cache[$threadId] = $subject;

        return $subject;
    }

    /**
     * Method to translate the native content states into states that the
     * indexer can use.
     *
     * @param   integer   $item      The item state.
     * @param   ?integer  $category  The category state. [optional]
     *
     * @return  integer  The translated indexer state.
     *
     * @since   2.5
     */
    protected function translateState($item, $category = \null): int
    {
        // If category is present, factor in its states as well
        if ($category !== \null) {
            if ($category != 1) {
                $item = 0;
            }
        }

        // Translate the state
        return \intval($item == 1);
    }

    /**
     * What the index takes from a category: its messages are indexed again when one of these changes.
     *
     * @param   TableKunenaCategories  $table  The category.
     *
     * @return  array
     *
     * @since   Kunena 7.1.5
     */
    protected function categoryIndexState(TableKunenaCategories $table): array
    {
        return [
            (string) $table->accesstype,
            (int) $table->access,
            (int) $table->pubAccess,
            (int) $table->pubRecurse,
            (int) $table->adminAccess,
            (int) $table->adminRecurse,
            // The last two give the state of the categories in it too (onFinderAfterSave()).
            (int) $table->published,
            (int) $table->parentid,
        ];
    }

    /**
     * Take the messages of a category out of the results of the search, in one query. The empty checksum lets the indexer store each of
     * them again.
     *
     * @param   integer  $catid  The category.
     *
     * @return  void
     *
     * @since   Kunena 7.1.5
     */
    protected function hideMessagesOfCategory(int $catid): void
    {
        $db  = $this->getDatabase();
        $key = $db->quote($this->getUrl('', $this->extension, $this->layout));

        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__finder_links', 'l')
            . ' INNER JOIN ' . $db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('l.url') . ' = CONCAT(' . $key . ', ' . $db->quoteName('m.id') . ')'
            . ' SET ' . $db->quoteName('l.state') . ' = 0, ' . $db->quoteName('l.md5sum') . ' = ' . $db->quote('')
            . ' WHERE ' . $db->quoteName('m.catid') . ' = ' . $catid
        )->execute();
    }

    /**
     * Whether a category is published, with every section and category above it.
     *
     * @param   object  $category  The category.
     *
     * @return  boolean
     *
     * @since   Kunena 7.1.5
     */
    private static function isCategoryVisible(object $category): bool
    {
        for ($depth = 0; $category->exists() && $depth < 100; $depth++) {
            if ($category->published != 1) {
                return false;
            }

            $category = $category->getParent();
        }

        return $depth > 0;
    }

    /**
     * The id of a category and of all the categories in it.
     *
     * @param   integer  $catid  The category.
     *
     * @return  int[]
     *
     * @since   Kunena 7.1.5
     */
    protected function getCategoryTree(int $catid): array
    {
        $db      = $this->getDatabase();
        $tree    = [$catid];
        $parents = [$catid];

        while ($parents) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_categories'))
                ->whereIn($db->quoteName('parentid'), $parents);
            $parents = array_values(array_diff(array_map('intval', (array) $db->setQuery($query)->loadColumn()), $tree));
            $tree    = array_merge($tree, $parents);
        }

        return $tree;
    }

    /**
     * The ids of all the messages of a category or a topic, whatever their state.
     *
     * @param   string   $column  catid or thread.
     * @param   integer  $id      The category or the topic.
     *
     * @return  int[]
     *
     * @since   Kunena 7.1.5
     */
    protected function getMessageIds(string $column, int $id): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName($column) . ' = ' . $id)
            ->order($db->quoteName('id'));

        return array_map('intval', (array) $db->setQuery($query)->loadColumn());
    }

    /**
     * Method to retrieve the access level of the category
     *
     * @param   int $catid The id of the category
     *
     * @return  integer
     * @since   Kunena
     * @throws  \Exception
     */
    protected function getAccessLevel($catid): int
    {
        $category = KunenaCategoryHelper::get($catid);

        // Smart Search needs the id of a view level; the view levels of the site are read once (id => groups).
        if ($this->viewLevels === \null) {
            $db   = $this->getDatabase();
            $rows = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'rules']))->from($db->quoteName('#__viewlevels')))->loadObjectList();

            $this->viewLevels = [];

            foreach ($rows as $row) {
                $groups = json_decode((string) $row->rules, true);

                $this->viewLevels[(int) $row->id] = \is_array($groups) ? $groups : [];
            }
        }

        // The user groups of the site, for a category of a user group: their tree, and the groups of the administrators, who read
        // every category.
        if (($category->accesstype === 'joomla.group' || self::forRegisteredOnly() || self::hidesReplies()) && $this->userGroups === \null) {
            $db   = $this->getDatabase();
            $rows = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'parent_id']))->from($db->quoteName('#__usergroups')))->loadObjectList();

            $this->userGroups = ['parents' => [], 'always' => []];

            foreach ($rows as $row) {
                $this->userGroups['parents'][(int) $row->id] = (int) $row->parent_id;

                if (Access::checkGroup((int) $row->id, 'core.admin')) {
                    $this->userGroups['always'][] = (int) $row->id;
                }
            }
        }

        return KunenaFinderAccess::viewLevel(
            (string) $category->accesstype,
            (int) $category->access,
            (int) $category->pubAccess,
            $this->viewLevels,
            ($this->userGroups ?? []) + [
                'pubRecurse'   => (bool) $category->pubRecurse,
                'adminAccess'  => (int) $category->adminAccess === (int) $category->pubAccess ? 0 : (int) $category->adminAccess,
                'adminRecurse' => (bool) $category->adminRecurse,
            ]
        );
    }

    /**
     * Is the forum for its registered users only (the setting "Registered Users Only")?
     *
     * @return  boolean
     *
     * @since   Kunena 7.1.4
     */
    private static function forRegisteredOnly(): bool
    {
        return (bool) KunenaFactory::getConfig()->regOnly;
    }

    /**
     * Are the replies hidden from the guests ("Hide Replies For Guests")?
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    private static function hidesReplies(): bool
    {
        return (bool) KunenaFactory::getConfig()->teaser;
    }
}
