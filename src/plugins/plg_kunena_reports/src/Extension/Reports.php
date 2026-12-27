<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Reports
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Reports\Extension;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Event\GenericEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;

/**
 * The reports of posts become topics in a category for the moderators.
 *
 * @since   Kunena 8.0
 */
class Reports extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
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
        return ['onKunenaReportMessage' => 'onKunenaReportMessage'];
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
     * Does this report bring the number of users who reported the post to the number which holds it?
     *
     * @param   integer  $before     The number of reporters before this report.
     * @param   integer  $after      The number with the user of this report.
     * @param   integer  $threshold  The number of reporters which holds a post (0: never).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function reachesThreshold(int $before, int $after, int $threshold): bool
    {
        return $threshold > 0 && $before < $threshold && $after >= $threshold;
    }

    /**
     * The quoted post, cut where the report would be longer than a message may be: the report of a long post was not saved, and the
     * post was never held by its reports. There is room for what follows the quote and for the line above a second report.
     *
     * @param   string   $quoted  The text of the reported post.
     * @param   integer  $length  The number of bytes of the report before the quote.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function cutQuote(string $quoted, int $length): string
    {
        return mb_strcut($quoted, 0, max(0, KunenaMessage::MAX_LENGTH - $length - 3000), 'UTF-8');
    }

    /**
     * A user reports a post: a topic in the category of the reports (a second report of the post is a reply in that topic).
     *
     * @param   GenericEvent  $event  The event instance
     *
     * @return  void
     * @since   Kunena 8.0
     */
    public function onKunenaReportMessage(GenericEvent $event): void
    {
        $catid = isset($this->params) ? (int) $this->params->get('category', 0) : 0;

        if (!$catid) {
            return;
        }

        $category = KunenaCategoryHelper::get($catid);

        if (!$category->exists()) {
            return;
        }

        $this->loadLanguage();

        $message  = $event->getArgument('message');
        $topic    = $event->getArgument('topic');
        $reporter = $event->getArgument('reporter');
        $reason   = trim((string) $event->getArgument('reason', ''));
        $text     = trim((string) $event->getArgument('text', ''));
        $url      = (string) $event->getArgument('url', '');

        // A report of a post in the category of the reports is of no use.
        if (!$message || !$message->exists() || !$reporter || !$reporter->exists() || (int) $message->catid === $catid) {
            return;
        }

        try {
            // The names as text in the BBCode (the parser escapes them when the topic is shown; they were escaped here too, and "&"
            // read "&amp;"), without the characters which end a tag or the name of a quote (as KunenaMessageQuotes::block()).
            $plain      = static fn (string $name): string => trim(str_replace(['"', '[', ']'], '', $name));
            $name       = $plain($reporter->getName('', false));
            $profile    = Uri::getInstance()->toString(['scheme', 'host', 'port']) . $reporter->getURL(false);
            $author     = $message->getAuthor();
            $authorName = $plain($author->getName((string) $message->name, false));

            $quoted = KunenaParser::removeBlocks((string) $message->message, ['confidential']);
            $body   = Text::_('PLG_KUNENA_REPORTS_REPORTED_BY') . ' [url=' . $profile . ']' . $name . '[/url]';

            if ($reason !== '') {
                $body .= "\n[b]" . Text::_('PLG_KUNENA_REPORTS_REASON') . ':[/b] ' . $reason;
            }

            if ($text !== '') {
                $body .= "\n\n" . $text;
            }

            $body .= "\n\n[hr]\n[b][url=" . $url . ']' . Text::_('PLG_KUNENA_REPORTS_POST') . '[/url][/b] '
                . Text::sprintf('PLG_KUNENA_REPORTS_POST_BY', $authorName) . "\n"
                . '[quote="' . $authorName . ' post=' . (int) $message->id . ' userid=' . (int) $message->userid . '"]';
            $body .= self::cutQuote($quoted, \strlen($body)) . '[/quote]';

            $db = Factory::getContainer()->get(DatabaseInterface::class);

            // One report of a post after the other: two at the same moment both found no topic (two topics were made) and the list of the second
            // one replaced the list of the first (a reporter was not counted, the post was not held).
            KunenaMessageLock::run($db, 'report.' . (int) $message->id, function () use ($db, $message, $topic, $reporter, $category, $catid, $author, $name, $reason, $body, $event): void {
                $existing = $this->getReportTopicId($db, (int) $message->id);
                // The topic it points to when a moderator moved it with a shadow, or merged it: the reply was saved in the shadow, where nobody
                // sees it.
                $reportTopic = $existing ? KunenaTopicHelper::get($existing)->getTopic() : null;

                // The users who reported the post: a post which enough different users report is held for review.
                $reporters                          = $this->getReporters($db, (int) $message->id);
                $before                             = \count($reporters);
                $reporters[(int) $reporter->userid] = (int) $reporter->userid;

                // A moderator of the category is not held, as a global moderator is not: isModerator() without the category asked
                // only for a global moderator, and the posts of the moderators of the category were held.
                $threshold = (int) $this->params->get('holdThreshold', 0);
                // Held by the report which reaches the number, not by the ones after it: the list of the reporters stays when a
                // moderator approves the post, so one more report (also of a user who had reported it) held the post again after
                // every approval.
                $hold      = self::reachesThreshold($before, \count($reporters), $threshold) && (int) $message->hold === 0
                    && (int) $message->id !== (int) $topic->first_post_id && !$author->isModerator($message->getCategory());

                if ($hold) {
                    $body .= "\n\n[b]" . Text::sprintf('PLG_KUNENA_REPORTS_HELD', \count($reporters)) . '[/b]';
                }

                // A topic of the reports which a moderator deleted (in the trash) is no place for a new report: nobody sees it there, the
                // report starts a new topic (and replaces the row below).
                $deleted = $reportTopic && \in_array((int) $reportTopic->hold, [KunenaForum::DELETED, KunenaForum::TOPIC_DELETED], true);

                if ($reportTopic && $reportTopic->exists() && !$deleted) {
                    // A report of the post exists already: this one is a reply in the topic.
                    $reply          = $reportTopic->newReply(['message' => '[b]' . Text::sprintf('PLG_KUNENA_REPORTS_SUBJECT_AGAIN', $name) . "[/b]\n" . $body], $reporter);
                    $reply->hold    = 0;
                    // A report is no post of the reporter: the flood limit refused it when he had just posted.
                    $reply->skipFloodCheck();
                    $reply->save();

                    $messageId = (int) $message->id;
                    $json      = json_encode(array_values($reporters));
                    $query     = $db->createQuery()
                        ->update($db->quoteName('#__kunena_reports'))
                        ->set($db->quoteName('reports') . ' = ' . $db->quoteName('reports') . ' + 1')
                        ->set($db->quoteName('reporters') . ' = :reporters')
                        ->where($db->quoteName('message_id') . ' = :message')
                        ->bind(':reporters', $json)
                        ->bind(':message', $messageId, ParameterType::INTEGER);
                    $db->setQuery($query)->execute();
                } else {
                    $subject = mb_substr(Text::sprintf('PLG_KUNENA_REPORTS_SUBJECT', $name, $reason !== '' ? $reason : (string) $topic->subject), 0, 250);

                    [$newTopic, $newMessage] = $category->newTopic(['subject' => $subject, 'message' => $body], $reporter, ['category_id' => $catid]);

                    // A report is for the moderators to read: it is not held back for review.
                    $newMessage->hold = 0;
                    $newMessage->skipFloodCheck();
                    $newMessage->save();

                    $row = (object) ['message_id' => (int) $message->id, 'topic_id' => (int) $newTopic->id, 'reports' => 1, 'reporters' => json_encode(array_values($reporters)), 'created_time' => time()];

                    // A report of the same post which was deleted with its topic is replaced.
                    $db->setQuery($db->createQuery()->delete($db->quoteName('#__kunena_reports'))->where($db->quoteName('message_id') . ' = ' . (int) $message->id))->execute();
                    $db->insertObject('#__kunena_reports', $row);
                }

                $event->setArgument('handled', true);

                // Hold the post for review: it is not shown until a moderator approves it.
                if ($hold) {
                    $message->publish(KunenaForum::UNAPPROVED);
                }
            }, false);
        } catch (Exception $e) {
            // The report is not lost: the e-mail to the moderators still goes out.
            Log::add('Kunena reports: ' . $e->getMessage(), Log::ERROR, 'kunena');
        }
    }

    /**
     * The users who reported a message.
     *
     * @param   DatabaseInterface  $db         The database.
     * @param   int                $messageId  The reported message.
     *
     * @return  int[]  id => id
     *
     * @since   Kunena 8.0
     */
    protected function getReporters(DatabaseInterface $db, int $messageId): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName('reporters'))
            ->from($db->quoteName('#__kunena_reports'))
            ->where($db->quoteName('message_id') . ' = :message')
            ->bind(':message', $messageId, ParameterType::INTEGER);

        $list = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return \is_array($list) ? array_combine(array_map('intval', $list), array_map('intval', $list)) : [];
    }

    /**
     * The topic of the report of a message.
     *
     * @param   DatabaseInterface  $db         The database.
     * @param   int                $messageId  The reported message.
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    protected function getReportTopicId(DatabaseInterface $db, int $messageId): int
    {
        $query = $db->createQuery()
            ->select($db->quoteName('topic_id'))
            ->from($db->quoteName('#__kunena_reports'))
            ->where($db->quoteName('message_id') . ' = :message')
            ->bind(':message', $messageId, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult();
    }
}
