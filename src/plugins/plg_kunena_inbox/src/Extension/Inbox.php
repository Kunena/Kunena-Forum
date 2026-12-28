<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Inbox
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Inbox\Extension;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\GenericEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Event\KunenaGetPrivateEvent;
use Kunena\Forum\Libraries\Event\KunenaUserTabsEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxAttachments;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\KunenaPrivateInbox;
use RuntimeException;
use stdClass;

/**
 * An inbox for the users with the private messages and the notifications of the forum.
 *
 * @since   Kunena 8.0
 */
class Inbox extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * @var     boolean
     * @since   Kunena 8.0
     */
    protected $autoloadLanguage = true;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     * @since   Kunena 8.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onKunenaGetPrivate' => 'onKunenaGetPrivate',
            'onKunenaUserTabs'   => 'onKunenaUserTabs',
            'onKunenaInboxView'  => 'onKunenaInboxView',
            'onAjaxInbox'        => 'onAjaxInbox',
        ];
    }

    /**
     * @param   array  $config  config
     *
     * @since   Kunena 8.0
     */
    public function __construct(array $config = [])
    {
        // Do not load if Kunena version is not supported or Kunena is offline
        if (!(class_exists('Kunena\Forum\Libraries\Forum\KunenaForum') && KunenaForum::isCompatible('7.1') && KunenaForum::enabled())) {
            return;
        }

        // Call loadApi method to load Kunena constants
        KunenaForum::loadApi();

        parent::__construct($config);
    }

    /**
     * Get Kunena private message integration object.
     *
     * @param   KunenaGetPrivateEvent  $event  The event instance
     *
     * @return  void
     * @since   Kunena 8.0
     */
    public function onKunenaGetPrivate(KunenaGetPrivateEvent $event): void
    {
        if (!isset($this->params)) {
            return;
        }

        $event->stopPropagation();
        $event->setPrivate(new KunenaPrivateInbox($this->params));
    }

    /**
     * The inbox is a tab of the own profile.
     *
     * @param   KunenaUserTabsEvent  $event  The event instance
     *
     * @return  void
     * @since   Kunena 8.0
     */
    public function onKunenaUserTabs(KunenaUserTabsEvent $event): void
    {
        $profile = $event->getArgument('profile');
        $me      = $event->getArgument('me');
        $tabs    = $event->getArgument('tabs', []);

        if (!isset($this->params) || !$profile || !$me || !$me->exists() || !$profile->isMyself()) {
            return;
        }

        $input  = Factory::getApplication()->getInput();
        $toId   = $input->getInt('inboxto', 0);
        $open   = $toId > 0 || $input->getInt('inbox', 0) === 1 || $input->getInt('inboxopen', 0) > 0;
        $unread = InboxHelper::unreadCount((int) $me->userid);

        $this->loadLanguage();

        $tab          = new stdClass();
        $tab->title   = Text::_('PLG_KUNENA_INBOX_TAB') . ($unread ? ' (' . $unread . ')' : '');
        $tab->content = $this->render((int) $me->userid, $toId);
        $tab->active  = $open;

        if ($open) {
            foreach ($tabs as $other) {
                $other->active = false;
            }
        }

        $tabs['inbox'] = $tab;

        $event->setArgument('tabs', $tabs);
    }

    /**
     * The inbox as a page: the view of a menu item of the forum.
     *
     * @param   GenericEvent  $event  The event instance
     *
     * @return  void
     * @since   Kunena 8.0
     */
    public function onKunenaInboxView(GenericEvent $event): void
    {
        $me = $event->getArgument('me');

        if (!isset($this->params) || !$me || !$me->exists()) {
            return;
        }

        $this->loadLanguage();
        $event->setArgument('html', $this->render((int) $me->userid, (int) $event->getArgument('inboxto', 0)));
    }

    /**
     * The html of the inbox of a user.
     *
     * @param   int  $userid  The user.
     * @param   int  $toId    The user who is the recipient of a new message (the form is opened).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function render(int $userid, int $toId): string
    {
        $to     = $toId > 0 && $toId !== $userid ? KunenaUserHelper::get($toId) : null;

        // The name which the forum shows (the username is the name with which the user logs in, and the forum may keep it for
        // itself): the form sends the number of the user with it.
        $toName = $to && $to->exists() ? $to->getName('', false) : '';
        $toId   = $toName !== '' ? (int) $to->userid : 0;

        $messages      = (int) $this->params->get('private', 1);
        $notifications = (int) $this->params->get('notifications', 1);
        $token         = Session::getFormToken();
        $ajax          = Uri::root(true) . '/index.php?option=com_ajax&plugin=inbox&group=kunena&format=json';
        $emailOn       = InboxHelper::wantsEmail($userid, $this->params);
        $attachments   = (int) $this->params->get('attachments', 1);

        // The entry which a live notice opens (its conversation, or the post of a notification).
        $openId        = max(0, Factory::getApplication()->getInput()->getInt('inboxopen', 0));

        // The names of the users while a name is typed (the search of the users of the forum: only the names which it shows).
        $userSearch    = KunenaRoute::_('index.php?option=com_kunena&view=user&task=getusersmentionssearch&format=json', false);
        KunenaFactory::getTemplate()->addScript('user-autocomplete.js');

        // The look of the page: the colours of the template (the variables of Bootstrap), so it fits each template and its dark mode.
        $document = Factory::getApplication()->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()
                ->addInlineStyle((string) file_get_contents(__DIR__ . '/../../tmpl/inbox.css'), ['name' => 'plg_kunena_inbox.page']);
        }

        ob_start();
        include __DIR__ . '/../../tmpl/inbox.php';

        return (string) ob_get_clean();
    }

    /**
     * The pictures of the sender and of the recipient of each entry, for the list and the conversation of the inbox page (each user
     * once). An address is empty when the forum has no picture for the user: the page shows his first letter.
     *
     * @param   array  $items  The entries (InboxHelper::toArray()).
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    private function withAvatars(array $items): array
    {
        $urls = [];
        $url  = static function (int $id) use (&$urls): string {
            if ($id <= 0) {
                return '';
            }

            return $urls[$id] ??= (string) KunenaUserHelper::get($id)->getAvatarURL('thumb', 72);
        };

        foreach ($items as &$item) {
            $item['avatar']    = $url((int) $item['from_id']);
            $item['to_avatar'] = $item['type'] === 'message' ? $url((int) $item['to_id']) : '';
        }

        unset($item);

        return $items;
    }

    /**
     * The user with this name, by the name which the forum shows of its users (the login name only on a forum which shows the
     * login names). The typed name was looked up as a login name on every forum: on a forum which shows the real names the
     * answers told whether a login name exists, whose it is and whether it is one of the staff. A name which several users have
     * is nobody: a message does not go to the first of them.
     *
     * @param   string  $name  The name which was typed.
     *
     * @return  integer  The id of the user, or 0.
     *
     * @since   Kunena 8.0
     */
    private function findByShownName(string $name): int
    {
        if ($name === '') {
            return 0;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__users', 'a'))
            // As the suggestions: a blocked account with the same name made the name of the member nobody's.
            ->where($db->quoteName('a.block') . ' = 0')
            ->where(KunenaUserName::getSearchCondition($name, 'a', true));
        $ids = (array) $db->setQuery($query, 0, 2)->loadColumn();

        return \count($ids) === 1 ? (int) $ids[0] : 0;
    }

    /**
     * The requests of the inbox page (com_ajax).
     *
     * @param   AjaxEvent  $event  The event instance
     *
     * @return  void
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function onAjaxInbox(AjaxEvent $event): void
    {
        $app   = Factory::getApplication();
        $me    = KunenaUserHelper::getMyself();
        $input = $app->getInput();

        if (!isset($this->params)) {
            return;
        }

        $this->loadLanguage();

        if (!$me->exists()) {
            throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR_LOGIN'), 403);
        }

        // PHP drops all of a request which is larger than its limit (post_max_size), so the task was missing and the answer was the list: the
        // form took that for sent and emptied the message, which nobody got.
        if ($input->getMethod() === 'POST' && !$_POST) {
            KunenaFactory::loadLanguage('com_kunena', 'site');

            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_SIZE'), 400);
        }

        $userid = (int) $me->userid;
        $task   = $input->getCmd('task', 'list');

        // Everything which changes something needs the token.
        if (!\in_array($task, ['list', 'view', 'download', 'blocked', 'poll'], true) && !Session::checkToken('request')) {
            throw new RuntimeException(Text::_('JINVALID_TOKEN_NOTICE'), 403);
        }

        $ids = array_filter(array_map('intval', (array) $input->get('ids', [], 'array')));

        switch ($task) {
            case 'list':
                $filter = $input->getCmd('filter', 'all');
                $filter = \in_array($filter, ['all', 'message', 'notification', 'sent'], true) ? $filter : 'all';

                [$total, $items] = InboxHelper::getList($userid, $filter, max(0, $input->getInt('start', 0)), 20);

                $result = ['total' => $total, 'items' => $this->withAvatars($items), 'unread' => InboxHelper::unreadCount($userid)];
                break;
            case 'view':
                $result = ['items' => $this->withAvatars(InboxHelper::getThread($userid, $input->getInt('id', 0))), 'unread' => InboxHelper::unreadCount($userid)];
                break;
            case 'poll':
                // The live notices of the pages: what arrived after the last entry which the page knows. It changes nothing.
                // The newest id first: an entry which arrives between the questions comes with the next poll. Asked last, its id was taken as known
                // by the page, and its notice never came.
                $after  = max(0, $input->getInt('after', 0));
                $latest = InboxHelper::latestId($userid);
                $items  = $this->params->get('toast', 1) ? InboxHelper::newSince($userid, $after) : [];
                $new    = $items ? InboxHelper::countSince($userid, $after) : 0;

                // Each entry opens in the inbox: a message in its conversation, a notification on its post once the inbox has
                // marked it as read.
                foreach ($items as &$item) {
                    $item['open'] = KunenaRoute::_('index.php?option=com_kunena&view=inbox&inboxopen=' . (int) $item['id'], false);
                }

                unset($item);

                $result = ['unread' => InboxHelper::unreadCount($userid), 'latest' => $latest, 'items' => $items, 'new' => $new];
                break;
            case 'send':
                if (!$this->params->get('private', 1)) {
                    throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR'));
                }

                // A user who is banned from the forum can not write to others, like he can not post.
                if ($me->isBanned()) {
                    throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR_BANNED'), 403);
                }

                $replyTo  = $input->getInt('reply', 0);
                $username = trim(self::postedText($input, 'to'));

                // The form of a message to a user of a profile sends his number (its field shows the name which the forum
                // shows); a typed name is a username.
                $toId     = $replyTo ? 0 : max(0, $input->getInt('toid', 0));

                if ($toId && !KunenaUserHelper::get($toId)->exists()) {
                    throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR_RECIPIENT'));
                }

                if (!$replyTo && !$toId) {
                    $toId = $this->findByShownName($username);

                    if (!$toId) {
                        throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR_RECIPIENT'));
                    }
                }

                // The files are checked before anything is stored.
                $uploads = InboxAttachments::getUploads();
                InboxAttachments::check($uploads, $this->params);

                $id = InboxHelper::send($userid, $toId, self::postedText($input, 'subject'), (string) $input->get('body', '', 'raw'), $replyTo);

                InboxAttachments::store($id, $userid, $uploads);

                $result = ['message' => Text::_('PLG_KUNENA_INBOX_SENT_OK')];
                break;
            case 'download':
                InboxAttachments::download($userid, $input->getInt('id', 0));

                return;
            case 'block':
                $target = $input->getInt('id', 0);

                if (!$target) {
                    $target = $this->findByShownName(trim(self::postedText($input, 'to')));
                }

                InboxHelper::block($userid, $target);
                $result = ['blocked' => InboxHelper::getBlocked($userid)];
                break;
            case 'unblock':
                InboxHelper::unblock($userid, $input->getInt('id', 0));
                $result = ['blocked' => InboxHelper::getBlocked($userid)];
                break;
            case 'blocked':
                $result = ['blocked' => InboxHelper::getBlocked($userid)];
                break;
            case 'read':
                InboxHelper::markRead($userid, $ids);
                $result = ['unread' => InboxHelper::unreadCount($userid)];
                break;
            case 'delete':
                InboxHelper::delete($userid, $ids);
                $result = ['unread' => InboxHelper::unreadCount($userid)];
                break;
            case 'setmail':
                $value = $input->getInt('value', 1) ? 1 : 0;
                KunenaUserHelper::setJoomlaParam($userid, 'kunena_inbox_email', $value);
                $result = ['value' => $value];
                break;
            default:
                throw new RuntimeException(Text::_('PLG_KUNENA_INBOX_ERROR'));
        }

        $event->addResult($result);
    }

    /**
     * A text of the form as it was typed, as the text of the message. Not with the filter of a string, which takes a "<" for a tag: of the
     * subject "Price <5 euro" only "Price" was sent. It is escaped where it is shown.
     *
     * @param   Input   $input  The request.
     * @param   string  $name   Name of the field.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function postedText(Input $input, string $name): string
    {
        $value = $input->get($name, '', 'raw');

        return \is_scalar($value) ? (string) $value : '';
    }
}
