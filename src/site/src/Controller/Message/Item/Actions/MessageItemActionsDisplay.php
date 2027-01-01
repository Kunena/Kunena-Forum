<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Message\Item\Actions;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Event\KunenaGetButtonsEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageBookmarks;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReactions;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicAnswer;
use Kunena\Forum\Libraries\Html\KunenaIpLocation;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserWarnings;

/**
 * Class ComponentKunenaControllerMessageItemActionsDisplay
 *
 * @since   Kunena 4.0
 */
class MessageItemActionsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaTopic
     * @since   Kunena 6.0
     */
    public mixed $topic = null;

    /**
     * @var     KunenaMessage
     * @since   Kunena 6.0
     */
    public $message;

    /**
     * @var     Registry
     * @since   Kunena 6.0
     */
    public mixed $messageButtons = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Message/Item/Actions';

    public mixed $category = null;

    public mixed $message_closed = null;

    public mixed $quickReply = null;

    public mixed $url = null;

    public mixed $ipLink = null;

    /**
     * The reactions of the message which were given, in the order of the list: [reaction => number].
     *
     * @since   Kunena 8.0
     */
    public array $reactionCounts = [];

    /**
     * The reaction of the user on the message, null when he has none.
     *
     * @since   Kunena 8.0
     */
    public ?string $reactionMine = null;

    /**
     * The reactions which the user can give to the message (empty when he may not react).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    public array $reactionList = [];

    /**
     * The address of the task react of the message, without the reaction.
     *
     * @since   Kunena 8.0
     */
    public string $reactionUrl = '';

    /**
     * Prepare message actions display.
     *
     * @return  boolean|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $mesid = $this->input->getInt('mesid');
        $me    = KunenaUserHelper::getMyself();

        $this->message  = KunenaMessage::getInstance($mesid);
        $this->topic    = $this->message->getTopic();
        $this->category = $this->topic->getCategory();

        $id     = $this->message->thread;
        $catid  = $this->message->catid;
        $token  = Session::getFormToken();
        $Itemid = (int) KunenaRoute::getItemID("index.php?option=com_kunena&view=topic&catid={$catid}&id={$id}");

        $task   = "index.php?option=com_kunena&view=topic&task=%s&catid={$catid}&id={$id}&mesid={$mesid}&Itemid={$Itemid}&{$token}=1";
        $layout = "index.php?option=com_kunena&view=topic&layout=%s&catid={$catid}&id={$id}&mesid={$mesid}&Itemid={$Itemid}";

        $this->messageButtons = new Registry();
        $this->message_closed = null;

        $ktemplate   = KunenaFactory::getTemplate();
        $fullactions = $ktemplate->params->get('fullactions');

        $button = (bool) $fullactions;

        $this->quickReply = null;

        // The reactions: the ones which were given (also for the guests and in a locked topic), and the list to choose from when
        // the user may react.
        $reactions            = KunenaMessageReactions::parse(isset($this->config->reactions) ? (string) $this->config->reactions : '');
        $this->reactionCounts = $reactions !== [] ? KunenaMessageReactions::sort(KunenaMessageReactions::getCounts((int) $this->message->id), $reactions) : [];
        $this->reactionMine   = $reactions !== [] ? KunenaMessageReactions::getMine((int) $this->message->id, (int) $me->userid) : null;
        $this->reactionList   = !$this->config->readOnly && KunenaMessageReactions::mayReact($this->topic, $this->message, $me, $reactions) ? $reactions : [];
        $this->reactionUrl    = \sprintf($task, 'react');

        if ($this->config->readOnly) {
            return false;
        }

        // Reply / Quote
        if ($this->message->isAuthorised('reply')) {
            $this->quickReply = $this->config->quickReply;

            $this->messageButtons->set(
                'reply',
                $this->getButton(
                    \sprintf($layout, 'reply'),
                    'reply',
                    'message',
                    'communication',
                    'reply',
                    $button,
                    KunenaIcons::pencil(),
                ),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'reply_dropdown',
                $this->getButton(
                    \sprintf($layout, 'reply'),
                    'reply',
                    'message',
                    'communication',
                    'reply',
                    true,
                    KunenaIcons::pencil(),
                ),
            );

            if ($me->exists() && $this->config->quickReply) {
                $this->messageButtons->set(
                    'quickReply',
                    $this->getButton(
                        \sprintf($layout, 'reply'),
                        'quickReply',
                        'message',
                        'communication',
                        "kreply{$mesid}",
                        $button,
                        KunenaIcons::pencil(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'quickReply_dropdown',
                    $this->getButton(
                        \sprintf($layout, 'reply'),
                        'quickReply',
                        'message',
                        'communication',
                        "kreply{$mesid}",
                        true,
                        KunenaIcons::pencil(),
                    ),
                );
            }

            $this->messageButtons->set(
                'quote',
                $this->getButton(
                    \sprintf($layout, 'reply&quote=1'),
                    'quote',
                    'message',
                    'communication',
                    'quote',
                    $button,
                    KunenaIcons::quote(),
                ),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'quote_dropdown',
                $this->getButton(
                    \sprintf($layout, 'reply&quote=1'),
                    'quote',
                    'message',
                    'communication',
                    'quote',
                    true,
                    KunenaIcons::quote(),
                ),
            );
        } elseif (!$me->isModerator($this->topic->getCategory())) {
            // User is not allowed to write a post.
            $this->message_closed = $this->topic->locked ? Text::_('COM_KUNENA_POST_LOCK_SET') :
                ($me->exists() ? Text::_('COM_KUNENA_REPLY_USER_REPLY_DISABLED') : '');
        }

        $login = KunenaLogin::getInstance();

        if (
            (!$this->message->isAuthorised('reply') && !$this->message_closed && $login->enabled() && !$this->message->hold
            && !$this->config->readOnly) || (!$this->message->isAuthorised('reply') && !$this->topic->locked && $login->enabled()
            && !$me->userid && !$this->message->hold && !$this->config->readOnly)
        ) {
            $loginurl  = Route::_('index.php?option=com_users&view=login&return=' . base64_encode((string) Uri::getInstance()));
            $logintext = \sprintf('<a class="btn-link" href="%s" rel="nofollow">%s</a>', $loginurl, Text::_('JLOGIN'));

            if ($login->getRegistrationUrl()) {
                $register = ' ' . Text::_('COM_KUNENA_LOGIN_OR') . ' <a class="btn-link" href="' . $login->getRegistrationUrl()
                    . '">' . Text::_('COM_KUNENA_PROFILEBOX_CREATE_ACCOUNT') . '</a>';
            } else {
                $register = '';
            }

            echo '<p class="p-3 mb-0">' . Text::sprintf('COM_KUNENA_LOGIN_PLEASE', $logintext, $register) . '</p>';
        }

        // Thank you.
        if (isset($this->message->thankyou)) {
            if ($this->message->isAuthorised('thankyou') && !\array_key_exists($me->userid, $this->message->thankyou)) {
                $this->messageButtons->set(
                    'thankyou',
                    $this->getButton(
                        \sprintf($task, 'thankyou'),
                        'thankyou',
                        'message',
                        'user',
                        'thankyou',
                        false,
                        KunenaIcons::thumbsup(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'thankyou_dropdown',
                    $this->getButton(
                        \sprintf($task, 'thankyou'),
                        'thankyou',
                        'message',
                        'user',
                        'thankyou',
                        true,
                        KunenaIcons::thumbsup(),
                    ),
                );
            }
        }

        // Unthank you

        if ($this->config->showThankYou) {
            if ($this->message->isAuthorised('unthankyou') && \array_key_exists($me->userid, $this->message->thankyou)) {
                $this->messageButtons->set(
                    'unthankyou',
                    $this->getButton(
                        \sprintf($task, 'unthankyou&userid=' . $me->userid),
                        'unthankyou',
                        'message',
                        'user',
                        'unthankyou',
                        false,
                        KunenaIcons::thumbsdown(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'unthankyou_dropdown',
                    $this->getButton(
                        \sprintf($task, 'unthankyou&userid=' . $me->userid),
                        'unthankyou',
                        'message',
                        'user',
                        'unthankyou',
                        true,
                        KunenaIcons::thumbsdown(),
                    ),
                );
            }
        }

        // Accept the reply as the answer of the topic (or remove it): the author of the topic and the moderators.
        $acceptedAnswers = !isset($this->config->acceptedAnswers) || (bool) $this->config->acceptedAnswers;
        $moderator       = $me->isModerator($this->category);

        if (KunenaTopicAnswer::mayChoose($this->topic, $this->message, $me, $moderator, $acceptedAnswers)) {
            $answerName = KunenaTopicAnswer::isAnswer($this->topic, $this->message) ? 'unanswer' : 'answer';

            $this->messageButtons->set(
                'answer',
                $this->getButton(\sprintf($task, 'answer') . '&on=' . (int) ($answerName === 'answer'), $answerName, 'message', 'user', $answerName, false, KunenaIcons::check()),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'answer_dropdown',
                $this->getButton(\sprintf($task, 'answer') . '&on=' . (int) ($answerName === 'answer'), $answerName, 'message', 'user', $answerName, true, KunenaIcons::check()),
            );
        }

        // Bookmark the message for the user (My bookmarks), or remove his bookmark.
        if (KunenaMessageBookmarks::mayBookmark($me, !isset($this->config->bookmarks) || (bool) $this->config->bookmarks)) {
            $bookmarkName = KunenaMessageBookmarks::isBookmarked((int) $this->message->id, (int) $me->userid) ? 'unbookmark' : 'bookmark';

            $this->messageButtons->set(
                'bookmark',
                $this->getButton(\sprintf($task, 'bookmark') . '&on=' . (int) ($bookmarkName === 'bookmark'), $bookmarkName, 'message', 'user', $bookmarkName, false, KunenaIcons::bookmark()),
            );
            $this->messageButtons->set(
                'bookmark_dropdown',
                $this->getButton(\sprintf($task, 'bookmark') . '&on=' . (int) ($bookmarkName === 'bookmark'), $bookmarkName, 'message', 'user', $bookmarkName, true, KunenaIcons::bookmark()),
            );
        }

        // Report this.
        if ($this->config->reportMsg && $me->exists()) {
            if (
                $me->isModerator($this->topic->getCategory()) || $this->config->userReport
                || (!$this->config->userReport && $me->userid != $this->message->userid)
            ) {
                $this->messageButtons->set(
                    'report',
                    $this->getButton(
                        \sprintf($layout, '#report' . $mesid),
                        'report',
                        'message',
                        'user',
                        'btn_report',
                        $button,
                        KunenaIcons::report(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'report_dropdown',
                    $this->getButton(
                        \sprintf($layout, '#report' . $mesid),
                        'report',
                        'message',
                        'user',
                        'btn_report',
                        true,
                        KunenaIcons::report(),
                    ),
                );
            }
        }

        // Moderation and own post actions.
        if ($this->message->isAuthorised('edit')) {
            if ($me->userid == $this->message->userid && $this->config->userEdit) {
                // Allow edit message when enabled.
                $this->message_closed = null;
            }

            $this->messageButtons->set(
                'edit',
                $this->getButton(
                    \sprintf($layout, 'edit'),
                    'edit',
                    'message',
                    'moderation',
                    'edit',
                    $button,
                    KunenaIcons::edit(),
                ),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'edit_dropdown',
                $this->getButton(
                    \sprintf($layout, 'edit'),
                    'edit',
                    'message',
                    'moderation',
                    'edit',
                    true,
                    KunenaIcons::edit(),
                ),
            );
        }

        if ($this->message->isAuthorised('move')) {
            $this->messageButtons->set(
                'moderate',
                $this->getButton(
                    \sprintf($layout, 'moderate'),
                    'moderate',
                    'message',
                    'moderation',
                    'edit',
                    $button,
                    KunenaIcons::shield(),
                ),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'moderate_dropdown',
                $this->getButton(
                    \sprintf($layout, 'moderate'),
                    'moderate',
                    'message',
                    'moderation',
                    'edit',
                    true,
                    KunenaIcons::shield(),
                ),
            );
        }

        // Not for a message of a topic in the trash: the approval is refused there (the topic is restored first). Nor for a reply which
        // waits for its date (scheduled, not held for review): it is published on that date, the approval refuses it.
        $waitsForItsDate = (int) $this->message->scheduled_time && !(int) $this->message->scheduled_review;

        if ($this->message->hold == 1 && (int) $this->message->getTopic()->hold < 2 && !$waitsForItsDate) {
            if ($this->message->isAuthorised('approve')) {
                $this->messageButtons->set(
                    'publish',
                    $this->getButton(
                        \sprintf($task, 'approve'),
                        'approve',
                        'message',
                        'moderation',
                        'approve',
                        $button,
                        KunenaIcons::check(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'publish_dropdown',
                    $this->getButton(
                        \sprintf($task, 'approve'),
                        'approve',
                        'message',
                        'moderation',
                        'approve',
                        true,
                        KunenaIcons::check(),
                    ),
                );
            }

            // Only with the right to delete it, as for the other messages: its author saw a Delete which the task refused (a reply
            // under "only without replies", a locked topic).
            if ($this->message->isAuthorised('delete')) {
                $this->messageButtons->set(
                    'delete',
                    $this->getButton(
                        \sprintf($task, 'delete'),
                        'delete',
                        'message',
                        'moderation',
                        'delete',
                        $button,
                        KunenaIcons::delete(),
                    )->set('confirm', Text::_('COM_KUNENA_MESSAGE_DELETE_CONFIRM')),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'delete_dropdown',
                    $this->getButton(
                        \sprintf($task, 'delete'),
                        'delete',
                        'message',
                        'moderation',
                        'delete',
                        true,
                        KunenaIcons::delete(),
                    )->set('confirm', Text::_('COM_KUNENA_MESSAGE_DELETE_CONFIRM')),
                );
            }
        } elseif ($this->message->hold == 2 || $this->message->hold == 3) {
            // Not in a topic in the trash, which is restored as a whole (the task refuses it, as for the approval above).
            if ($this->message->isAuthorised('undelete') && (int) $this->message->getTopic()->hold < 2) {
                $this->messageButtons->set(
                    'undelete',
                    $this->getButton(
                        \sprintf($task, 'undelete'),
                        'undelete',
                        'message',
                        'moderation',
                        'undelete',
                        $button,
                        KunenaIcons::back(),
                    ),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'undelete_dropdown',
                    $this->getButton(
                        \sprintf($task, 'undelete'),
                        'undelete',
                        'message',
                        'moderation',
                        'undelete',
                        true,
                        KunenaIcons::back(),
                    ),
                );
            }

            if ($this->message->getTopic()->isAuthorised('permdelete')) {
                $this->messageButtons->set(
                    'permdelete',
                    $this->getButton(
                        \sprintf($task, 'permdelete'),
                        'permdelete',
                        'message',
                        'moderation',
                        'permdelete',
                        $button,
                        KunenaIcons::delete(),
                    )->set('confirm', Text::_('COM_KUNENA_MESSAGE_PERMDELETE_CONFIRM')),
                );

                // Dropdown Item version
                $this->messageButtons->set(
                    'permdelete_dropdown',
                    $this->getButton(
                        \sprintf($task, 'permdelete'),
                        'permdelete',
                        'message',
                        'moderation',
                        'permdelete',
                        true,
                        KunenaIcons::delete(),
                    )->set('confirm', Text::_('COM_KUNENA_MESSAGE_PERMDELETE_CONFIRM')),
                );
            }
        } elseif ($this->message->isAuthorised('delete')) {
            $this->messageButtons->set(
                'delete',
                $this->getButton(
                    \sprintf($task, 'delete'),
                    'delete',
                    'message',
                    'moderation',
                    'delete',
                    $button,
                    KunenaIcons::delete(),
                )->set('confirm', Text::_('COM_KUNENA_MESSAGE_DELETE_CONFIRM')),
            );

            // Dropdown Item version
            $this->messageButtons->set(
                'delete_dropdown',
                $this->getButton(
                    \sprintf($task, 'delete'),
                    'delete',
                    'message',
                    'moderation',
                    'delete',
                    true,
                    KunenaIcons::delete(),
                )->set('confirm', Text::_('COM_KUNENA_MESSAGE_DELETE_CONFIRM')),
            );
        }

        // Ban the author in one step (a box with the reason): a moderator, for a user who is no admin or moderator and is not banned.
        // A warning with points for the author of the message: the moderators of the category, for a user who is no administrator
        // (nor a moderator, unless they are administrators). Their warnings may ban him automatically (KunenaUserWarnings).
        $author = KunenaUserHelper::get((int) $this->message->userid);

        if (
            $this->message->userid && KunenaUserWarnings::mayWarn(
                !isset($this->config->warnings) || (bool) $this->config->warnings,
                $me->isModerator($this->category),
                (int) $me->userid,
                (int) $author->userid,
                $author->exists(),
                $author->isAdmin(),
                $author->isModeratorAnywhere(),
                $me->isAdmin(),
            )
        ) {
            foreach (['warn' => false, 'warn_dropdown' => true] as $key => $dropdown) {
                $this->messageButtons->set(
                    $key,
                    $this->getButton('#warn' . (int) $this->message->id, 'warn', 'message', 'moderation', $key, $dropdown, KunenaIcons::flag())->set('modal', 'modal'),
                );
            }
        }

        if (!empty($this->config->quickBan) && $me->exists() && $me->isModerator($this->category) && $this->message->userid && $this->message->userid != $me->userid) {
            $quickBan = KunenaBan::getInstanceByUserid((int) $this->message->userid, true);
            $canBan   = false;

            try {
                $canBan = $quickBan->canBan();
            } catch (Exception) {
                // The author can not be banned by this user.
            }

            if ($canBan && !$quickBan->isEnabled()) {
                foreach (['ban' => false, 'ban_dropdown' => true] as $key => $dropdown) {
                    $this->messageButtons->set(
                        $key,
                        $this->getButton('#ban' . (int) $this->message->id, 'ban', 'message', 'moderation', $key, $dropdown, KunenaIcons::shield())->set('modal', 'modal'),
                    );
                }
            }
        }

        // Report the author to stopforumspam.com (admins and moderators; the message of another user who is no admin or moderator).
        if (
            !empty($this->config->stopForumSpamKey) && $me->exists() && $me->isModerator($this->category)
            && $this->message->userid != $me->userid && !empty($this->message->ip)
            && !($this->message->userid && KunenaUserHelper::get($this->message->userid)->isModeratorAnywhere())
        ) {
            foreach (['spam' => false, 'spam_dropdown' => true] as $key => $dropdown) {
                $this->messageButtons->set(
                    $key,
                    $this->getButton(
                        \sprintf($task, 'reportspam'),
                        'reportspam',
                        'message',
                        'moderation',
                        $key,
                        $dropdown,
                        KunenaIcons::report(),
                    )->set('confirm', Text::_('COM_KUNENA_REPORTSPAM_CONFIRM')),
                );
            }
        }

        // Show admins the IP address of the user.
        if (
            $this->category->isAuthorised('admin')
            || ($this->category->isAuthorised('moderate') && !$this->config->hideIp)
        ) {
            if (!empty($this->message->ip)) {
                // The address with its place (when a plugin gives it).
                $this->ipLink = KunenaIpLocation::html((string) $this->message->ip);
            } else {
                $this->ipLink = '&nbsp;';
            }
        }

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('kunena');

        $dispatcher->dispatch(
            'onKunenaGetButtons',
            new KunenaGetButtonsEvent(
                'onKunenaGetButtons',
                ['context' => 'message.action', 'buttons' => $this->messageButtons, 'object' => $this],
            ),
        );

        return null;
    }

    /**
     * @param   string       $url     Target link (do not route it).
     * @param   string       $name    Name of the button.
     * @param   string       $scope   Scope of the button.
     * @param   string       $type    Type of the button.
     * @param   string|null  $id      Id of the button.
     * @param   bool         $normal  Define if the button will have the class btn or btn-small
     *
     * @param   string  $icon    icon
     *
     * @return  KunenaLayout
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getButton($url, $name, $scope, $type, $id = null, $normal = true, $icon = '')
    {
        return KunenaLayout::factory('Widget/Button')
            ->setProperties(
                ['url'  => $url, 'name' => $name, 'scope' => $scope,
                 'type' => $type, 'id' => 'btn_' . $id, 'normal' => $normal, 'icon' => $icon, ],
            );
    }
}
