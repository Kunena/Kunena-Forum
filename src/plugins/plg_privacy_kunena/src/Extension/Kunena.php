<?php

/**
 * Kunena Privacy Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Privacy
 *
 * @copyright       Copyright (C) 2023 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Privacy\Kunena\Extension;

// No direct access
\defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Event\Privacy\CanRemoveDataEvent;
use Joomla\CMS\Event\Privacy\CollectCapabilitiesEvent;
use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Component\Privacy\Administrator\Export\Domain;
use Joomla\Component\Privacy\Administrator\Plugin\PrivacyPlugin;
use Joomla\Component\Privacy\Administrator\Removal\Status;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Email\KunenaMailQueue;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReporters;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Privacy\Kunena\Helper\KunenaHelper;
use Throwable;

/**
 * Plug-in to prevent Registering with Disposable Email Addresses
 *
 * @since  6.1.0
 */
class Kunena extends PrivacyPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * The array keys are event names and the value can be:
     *
     *  - The method name to call (priority defaults to 0)
     *  - An array composed of the method name to call and the priority
     *
     * @since   Kunena 7.0.0
     */
    public static function getSubscribedEvents(): array
    {
        // In every application: Joomla exports the data of a request through its web services (the API) too, without those of the forum.
        return [
            'onPrivacyCanRemoveData'            => 'onPrivacyCanRemoveData',
            'onPrivacyExportRequest'            => 'onPrivacyExportRequest',
            'onPrivacyRemoveData'               => 'onPrivacyRemoveData',
            'onPrivacyCollectAdminCapabilities' => 'onPrivacyCollectAdminCapabilities',
        ];
    }

    /**
     * Performs validation to determine if the data associated with a remove information request can be processed
     *
     * This event will not allow a Super User account to be removed
     *
     * @param   CanRemoveDataEvent  $event  The request event
     *
     * @return  void
     *
     * @since   3.9.0
     */
    public function onPrivacyCanRemoveData(CanRemoveDataEvent $event)
    {
        $user   = $event->getUser();
        $status = new Status();

        if (!$user) {
            $event->addResult($status);

            return;
        }

        if ($user->authorise('core.admin')) {
            $status->canRemove = false;
            $status->reason    = Text::_('PLG_PRIVACY_KUNENA_ERROR_CANNOT_REMOVE_SUPER_USER');
        }

        $event->addResult($status);
    }

    /**
     * Processes an export request for Kunena user data
     *
     * This event will collect data for the following Kunena tables:
     *
     * - #__kunena_announcement
     * - #__kunena_attachments
     * - #__kunena_logs
     * - #__kunena_messages > #__kunena_messages_text
     * - #__kunena_polls_users > #__kunena_polls
     * - #__kunena_private
     * - #__kunena_rate
     * - #__kunena_thankyou
     * - #__kunena_topics
     * - #__kunena_users
     * - #__kunena_user_banned
     *
     * @param   ExportRequestEvent  $event  The request event
     *
     * @return  void
     *
     * @since   3.9.0
     */
    public function onPrivacyExportRequest(ExportRequestEvent $event)
    {
        $user = $event->getUser();

        if (!$user) {
            return;
        }

        $domains   = [];
        $domains[] = $this->createKunenaUserDomain($user->id);
        $domains[] = $this->createKunenaAnnouncementDomain($user->id);
        $domains[] = $this->createKunenaAttachmentsDomain($user->id);
        $domains[] = $this->createKunenaLogsDomain($user->id);
        $domains[] = $this->createKunenaMessagesDomain($user->id);
        $domains[] = $this->createKunenaPollsDomain($user->id);
        $domains[] = $this->createKunenaPrivateDomain($user->id);
        $domains[] = $this->createKunenaRateDomain($user->id);
        $domains[] = $this->createKunenaThankyouDomain($user->id);
        $domains[] = $this->createKunenaTopicsDomain($user->id);
        $domains[] = $this->createKunenaUserbannedDomain($user->id);

        // The data of Kunena 8.0.
        $domains[] = $this->createKunenaTableDomain('drafts', '#__kunena_drafts', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('follows', '#__kunena_user_follow', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('ignores', '#__kunena_user_ignore', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('reactions', '#__kunena_reactions', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('thankyou_rewards', '#__kunena_thankyou_rewards', 'user_id', $user->id);
        $domains[] = $this->createKunenaEditsDomain($user->id);
        $domains[] = $this->createKunenaTableDomain('digest', '#__kunena_digest', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('bookmarks', '#__kunena_bookmarks', 'user_id', $user->id);
        // Without the moderator who gave the warning, as his bans are exported without the moderators.
        $domains[] = $this->createKunenaTableDomain('warnings', '#__kunena_warnings', 'user_id', $user->id, null, ['moderator_id']);
        // What the removal of the data deletes is exported too: the karma he gave, and his subscriptions and favourites (the
        // categories and the topics). They were left out of the export.
        $domains[] = $this->createKunenaTableDomain('karma', '#__kunena_karma', 'userid', $user->id);
        $domains[] = $this->createKunenaTableDomain('categories', '#__kunena_user_categories', 'user_id', $user->id);
        // A name of its own: "kunena_user_topics" is the domain of the topics he started, an export had it twice.
        $domains[] = $this->createKunenaTableDomain('topic_subscriptions', '#__kunena_user_topics', 'user_id', $user->id);

        // And which topics he read, and his visits: deleted by the removal, and not in the export.
        $domains[] = $this->createKunenaTableDomain('read', '#__kunena_user_read', 'user_id', $user->id);
        $domains[] = $this->createKunenaTableDomain('sessions', '#__kunena_sessions', 'userid', $user->id);

        // The messages which he reported (plugin Kunena - Reports), without the other reporters.
        $reports = $this->createDomain('kunena_user_reports', 'kunena_user_reports_data');

        foreach (array_keys(KunenaMessageReporters::reportedBy((int) $user->id)) as $messageId) {
            $reports->addItem($this->createItemFromArray(['message_id' => $messageId], $messageId));
        }

        $domains[] = $reports;

        try {
            $domains[] = $this->createKunenaTableDomain('inbox_received', '#__kunena_inbox', 'user_id', $user->id, null, ['deleted_sender']);
            // Only the private messages which he sent. A notification (a subscription, a follow, a thank you, a report) has the
            // user who caused it as its sender: his export had the notifications of the subscribers of his topics, of his followers
            // and of the moderators, with their ids and when they read them. Nor when the recipient read or deleted a message: the inbox does
            // not tell him.
            $domains[] = $this->createKunenaTableDomain('inbox_sent', '#__kunena_inbox', 'sender_id', $user->id, static fn (array $item): bool => ($item['type'] ?? '') === 'message', ['read_time', 'deleted_recipient']);
            // The files which he sent (not the name under which the server keeps a file), and the users whom he blocked.
            $domains[] = $this->createKunenaTableDomain('inbox_attachments', '#__kunena_inbox_attachments', 'user_id', $user->id, null, ['stored']);
            $domains[] = $this->createKunenaTableDomain('inbox_blocks', '#__kunena_inbox_blocks', 'user_id', $user->id);
        } catch (Exception) {
            // The inbox plugin is not installed.
        }

        $event->addResult($domains);
    }

    /**
     * Removes the data associated with a remove information request
     *
     * This event will pseudoanonymise the user data
     *
     * @param   RemoveDataEvent  $event  The remove data event
     *
     * @return  void
     *
     * @since   3.9.0
     */
    public function onPrivacyRemoveData(RemoveDataEvent $event)
    {
        $user = $event->getUser();

        // This plugin only processes data for registered user accounts
        if (!$user) {
            return;
        }

        $anonymizedname = 'User ID ' . $user->id;

        // Anonymize User name in messages
        KunenaHelper::anomynizeUserData('#__kunena_messages', 'userid', $user->id, 'name', $anonymizedname);
        KunenaHelper::anomynizeUserData('#__kunena_messages', 'userid', $user->id, 'ip', '');
        // The address of the form of an older version, or of a post which he wrote as a guest and which was given to him.
        KunenaHelper::anomynizeUserData('#__kunena_messages', 'userid', $user->id, 'email', '');

        // Anonymize User name in topics
        KunenaHelper::anomynizeUserData('#__kunena_topics', 'first_post_userid', $user->id, 'first_post_guest_name', $anonymizedname);
        KunenaHelper::anomynizeUserData('#__kunena_topics', 'last_post_userid', $user->id, 'last_post_guest_name', $anonymizedname);

        // Delete Kunena User Profile
        KunenaHelper::deleteUserData('#__kunena_users', 'userid', $user->id);

        // And the files of his uploaded avatar, as the deletion of the user does (plugin System - Kunena): Joomla's removal keeps
        // the account, so that deletion does not run, and his photo stayed at its address in the media folder.
        foreach (glob(JPATH_ROOT . '/media/kunena/avatars/users/avatar' . (int) $user->id . '.*') ?: [] as $file) {
            @unlink($file);
        }

        foreach (glob(JPATH_ROOT . '/media/kunena/avatars/resized/size*/users/avatar' . (int) $user->id . '.*') ?: [] as $file) {
            @unlink($file);
        }

        // Delete User Category / Topic subscriptions, User Topic / Message Read status
        KunenaHelper::deleteUserData('#__kunena_user_categories', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_topics', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_read', 'user_id', $user->id);

        // Delete miscellaneous
        KunenaHelper::deleteUserData('#__kunena_logs', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_logs', 'target_user', $user->id);
        $this->deleteReportsToStopForumSpam((string) ($event->getRequest()->email ?? ''));
        // The topics which he rated get the rating of the other ratings, and the users whom he thanked the number of the thanks
        // which are left: both numbers are stored, and kept his ratings and his thanks.
        $rated = KunenaRateHelper::topicsRatedBy((int) $user->id);
        KunenaHelper::deleteUserData('#__kunena_rate', 'userid', $user->id);
        KunenaRateHelper::recountTopics($rated);
        KunenaHelper::deleteUserData('#__kunena_thankyou', 'userid', $user->id);
        KunenaHelper::deleteUserData('#__kunena_thankyou', 'targetuserid', $user->id);
        KunenaHelper::deleteUserData('#__kunena_thankyou_rewards', 'user_id', $user->id);
        KunenaMessageThankyouHelper::recount();
        KunenaHelper::deleteUserData('#__kunena_users_banned', 'userid', $user->id);

        // The data of Kunena 8.0: drafts, follows, ignore list, karma, session, poll votes and the private parts he may read.
        KunenaHelper::deleteUserData('#__kunena_drafts', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_follow', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_follow', 'followed_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_ignore', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_user_ignore', 'ignored_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_karma', 'userid', $user->id);
        // Also the karma which other users gave him (as the thank yous, the follows and the ignores, which go in both directions):
        // those rows stayed, with his id.
        KunenaHelper::deleteUserData('#__kunena_karma', 'target_userid', $user->id);
        KunenaHelper::deleteUserData('#__kunena_reactions', 'user_id', $user->id);
        // The versions which he made of the posts of other users stay in their history, without his id (they were deleted: the
        // history of those posts lost them). The versions of his own posts go with the rest of his data.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages_history', 'h'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('h.message_id'))
            ->set($db->quoteName('h.edited_by') . ' = 0')
            ->where($db->quoteName('h.edited_by') . ' = :editor')
            ->where($db->quoteName('m.userid') . ' <> :author')
            ->bind(':editor', $user->id, ParameterType::INTEGER)
            ->bind(':author', $user->id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
        KunenaHelper::deleteUserData('#__kunena_messages_history', 'edited_by', $user->id);
        KunenaHelper::deleteUserData('#__kunena_digest', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_bookmarks', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_warnings', 'user_id', $user->id);
        KunenaHelper::deleteUserData('#__kunena_sessions', 'userid', $user->id);
        // His votes are taken off the polls before his rows of the voters go (the results had a vote more than the voters).
        KunenaPollHelper::takeOffVotesOf((int) $user->id);
        KunenaHelper::deleteUserData('#__kunena_polls_users', 'userid', $user->id);
        KunenaHelper::deleteUserData('#__kunena_private_user_map', 'user_id', $user->id);

        // His name and his address in the notifications which are still to be sent.
        KunenaMailQueue::forget((int) $user->id);

        // His id in the lists of who reported a message (plugin Kunena - Reports) stayed.
        KunenaMessageReporters::forget((int) $user->id);

        // The inbox (plugin Kunena - Inbox): his side of every message and notification is deleted as if he deleted it himself, so a
        // message stays for the other user until he deletes it too, and the blocks of and against him go.
        $inbox = InboxHelper::class;

        if (class_exists($inbox)) {
            try {
                $db    = Factory::getContainer()->get('DatabaseDriver');
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__kunena_inbox'))
                    ->where('(' . $db->quoteName('user_id') . ' = ' . (int) $user->id . ' OR ' . $db->quoteName('sender_id') . ' = ' . (int) $user->id . ')');
                $inbox::delete((int) $user->id, array_map(intval(...), (array) $db->setQuery($query)->loadColumn()));
                KunenaHelper::deleteUserData('#__kunena_inbox_blocks', 'user_id', $user->id);
                KunenaHelper::deleteUserData('#__kunena_inbox_blocks', 'blocked_id', $user->id);
            } catch (Exception) {
                // The inbox is not installed.
            }
        }

        // His nickname (the custom field which the forum shows as his name): his posts still had it.
        KunenaUserName::setDisplayName((int) $user->id, '');

        // The copies of the widgets showed his name until their time ended (as the plugin System - Kunena, when a user is deleted).
        KunenaLayoutCache::clear();

        // And his social accounts, which the cache of Joomla keeps (KunenaUserSocials).
        try {
            KunenaCacheHelper::clearKunena();
        } catch (Throwable) {
            // No cache.
        }
    }

    /**
     * Adds the Kunena Privacy Information to Joomla Privacy plugin.
     *
     * @param   CollectCapabilitiesEvent  $event  Event instance
     *
     * @since   6.1.0
     */
    public function onPrivacyCollectAdminCapabilities(CollectCapabilitiesEvent $event): void
    {
        $event->addResult(
            [
                'Kunena Privacy' => [
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_EMAIL'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_IP_ADDRESS'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_USERPROFILE'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_POSTS'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_RATINGS'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_STATISTICS'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_COOKIES'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_LOGS'),
                    Text::_('PLG_PRIVACY_KUNENA_CAPABILITY_SOCIAL'),
                ],
            ],
        );
    }

    /**
     * Create the domain for the user data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaUserDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user', 'kunena_user_data');
        $redacted = [];
        $excluded = [];
        $item     = KunenaHelper::getUserItems('#__kunena_users', 'userid', $userid, true);

        // A user who never used the forum has no profile of the forum: the domain is empty.
        if ($item === []) {
            return $domain;
        }

        $data = KunenaHelper::processUserData($item, $excluded, $redacted);

        $domain->addItem($this->createItemFromArray($data, $userid));

        return $domain;
    }

    /**
     * Create the domain for the user announcement data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaAnnouncementDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_announcement', 'kunena_user_announcement_data');
        $redacted = [];
        $excluded = [];
        $items    = KunenaHelper::getUserItems('#__kunena_announcement', 'created_by', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user attachments data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaAttachmentsDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_attachments', 'kunena_user_attachments_data');
        $redacted = [];
        $excluded = [];
        $items    = KunenaHelper::getUserItems('#__kunena_attachments', 'userid', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user logs data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaLogsDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_logs', 'kunena_user_logs_data');
        $redacted = [];
        // Not of whom the entry is and what it tells of him: the name, the e-mail address and the IP address of a reported spammer, the
        // reasons of a ban or a warning.
        $excluded = ['target_user', 'data'];
        $items    = KunenaHelper::getUserItems('#__kunena_logs', 'user_id', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * The entries of the log which tell that he was reported to StopForumSpam did not say whom they are of: they are found by the address in
     * them. His e-mail address, IP address and username stayed in the log.
     *
     * @param   string  $email  His e-mail address (of the request: the one of the account may be gone already).
     *
     * @since   Kunena 8.0
     */
    private function deleteReportsToStopForumSpam(string $email): void
    {
        if ($email === '') {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'data']))
            ->from($db->quoteName('#__kunena_logs'))
            ->where($db->quoteName('operation') . ' = ' . $db->quote(KunenaLog::LOG_USER_REPORT_STOPFORUMSPAM));

        foreach ($db->setQuery($query)->loadObjectList() as $entry) {
            $data = json_decode((string) $entry->data, true);

            if (\is_array($data) && strcasecmp((string) ($data['email_reported'] ?? ''), $email) === 0) {
                KunenaHelper::deleteUserData('#__kunena_logs', 'id', (int) $entry->id);
            }
        }
    }

    /**
     * Create the domain for the user messages data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaMessagesDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_messages', 'kunena_user_messages_data');
        $db       = $this->getDatabase();
        $redacted = [];
        $excluded = [];

        $query = $db->createQuery()
            ->select(['m.*', 't.message'])
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->join('LEFT', $db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.mesid'))
            ->where($db->quoteName('m.userid') . ' = :userid')
            ->bind(':userid', $userid, ParameterType::INTEGER);

        $items = $db->setQuery($query)->loadAssocList();

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user polls data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaPollsDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_polls', 'kunena_user_polls_data');
        $db       = $this->getDatabase();
        $redacted = [];
        $excluded = [];

        $query = $db->createQuery()
            ->select(['u.*', 'p.title'])
            ->from($db->quoteName('#__kunena_polls_users', 'u'))
            ->join('LEFT', $db->quoteName('#__kunena_polls', 'p') . ' ON ' . $db->quoteName('u.pollid') . ' = ' . $db->quoteName('p.id'))
            ->where($db->quoteName('u.userid') . ' = :userid')
            ->bind(':userid', $userid, ParameterType::INTEGER);

        $items = $db->setQuery($query)->loadAssocList();

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            // By its poll: a row of the voters has no id (the key is the poll and the user), it gave a warning for every vote.
            $domain->addItem($this->createItemFromArray($data, (int) $data['pollid']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user private data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaPrivateDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_private', 'kunena_user_private_data');
        $redacted = [];
        $excluded = ['params'];
        $items    = KunenaHelper::getUserItems('#__kunena_private', 'author_id', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain of the rows of a table which belong to the user.
     *
     * @param   string         $name    The name of the domain (kunena_user_<name>).
     * @param   string         $table   The table.
     * @param   string         $field   The column with the id of the user.
     * @param   int            $userid  The User ID
     * @param   callable|null  $keep    Which rows are exported (a row as an array gives true), all when null.
     * @param   string[]       $excluded  The columns which are not exported.
     *
     * @since   7.2
     */
    private function createKunenaTableDomain(string $name, string $table, string $field, int $userid, ?callable $keep = null, array $excluded = []): Domain
    {
        $domain = $this->createDomain('kunena_user_' . $name, 'kunena_user_' . $name . '_data');

        foreach (KunenaHelper::getUserItems($table, $field, $userid) as $item) {
            if ($keep && !$keep($item)) {
                continue;
            }

            $data = KunenaHelper::processUserData($item, $excluded, []);

            // The follows and the ignore list have no id of their own.
            $domain->addItem($this->createItemFromArray($data, $data['id'] ?? null));
        }

        return $domain;
    }

    /**
     * The former versions of the messages of the user (the edit history): his texts, whoever edited them. It was taken by the
     * editor: the export of a moderator had the former texts of the posts of other users which he edited (often what he took out of
     * them), and the export of a user lacked the former versions of his posts which a moderator edited.
     *
     * @param   int  $userid  The User ID
     *
     * @since   8.0
     */
    private function createKunenaEditsDomain(int $userid): Domain
    {
        $domain = $this->createDomain('kunena_user_edits', 'kunena_user_edits_data');
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery()
            ->select('h.*')
            ->from($db->quoteName('#__kunena_messages_history', 'h'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('h.message_id'))
            ->where($db->quoteName('m.userid') . ' = :userid')
            ->bind(':userid', $userid, ParameterType::INTEGER)
            ->order($db->quoteName('h.id'));

        foreach ((array) $db->setQuery($query)->loadAssocList() as $item) {
            $data = KunenaHelper::processUserData($item, [], []);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user rate data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaRateDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_rate', 'kunena_user_rate_data');
        $redacted = [];
        $excluded = [];
        $items    = KunenaHelper::getUserItems('#__kunena_rate', 'userid', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user thankyou data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaThankyouDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_thankyou', 'kunena_user_thankyou_data');
        $redacted = [];
        $excluded = ['targetuserid'];
        $items    = KunenaHelper::getUserItems('#__kunena_thankyou', 'userid', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['postid']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user topics data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaTopicsDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_topics', 'kunena_user_topics_data');
        $redacted = [];
        $excluded = ['first_post_message', 'last_post_message', 'last_post_userid', 'last_post_guest_name', 'params'];
        $items    = KunenaHelper::getUserItems('#__kunena_topics', 'first_post_userid', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }

    /**
     * Create the domain for the user banned data
     *
     * @param   int  $userid  The User ID
     *
     * @return  Domain
     *
     * @since   6.1.0
     */
    private function createKunenaUserbannedDomain(int $userid)
    {
        $domain   = $this->createDomain('kunena_user_banned', 'kunena_user_banned_data');
        $redacted = [];
        // The comments are the notes of the moderators (their ids and texts), which the site shows to the moderators only.
        $excluded = ['created_by', 'reason_private', 'modified_by', 'modified_time', 'params', 'comments'];
        $items    = KunenaHelper::getUserItems('#__kunena_users_banned', 'userid', $userid);

        foreach ($items as $item) {
            $data = KunenaHelper::processUserData($item, $excluded, $redacted);

            $domain->addItem($this->createItemFromArray($data, $data['id']));
        }

        return $domain;
    }
}
