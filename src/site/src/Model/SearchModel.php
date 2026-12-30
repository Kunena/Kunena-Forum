<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\String\StringHelper;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaSearchUserFilter;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Model\KunenaModel;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserName;

/**
 * Search Model for Kunena
 *
 * @since   Kunena 2.0
 */
class SearchModel extends KunenaModel
{
    /**
     * The number of different words and phrases which one search looks for.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public const int MAX_SEARCH_WORDS = 20;

    /**
     * The number of characters of a search which are looked at.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public const int MAX_SEARCH_LENGTH = 500;

    /**
     * The most tags of the hidden parts ([hide], [confidential], [private]) in a message whose text is searched.
     *
     * @since   Kunena 8.0
     */
    protected const int MAX_HIDDEN_PARTS = 100;

    /**
     * The most brackets "[" in a message whose text is searched, when parts of it are hidden from the searcher.
     *
     * @since   Kunena 8.0
     */
    protected const int MAX_BRACKETS = 5000;

    /**
     * @since   Kunena 6.0
     */
    protected mixed $error = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $total = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $messages = false;

    /**
     * @return  boolean|integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTotal()
    {
        $text = $this->getState('searchwords');
        $q    = \strlen($text);

        // A keyword which has nothing to look for (too short, or words of one letter only) is said, whatever the box "child
        // forums": the error came only when the box was unchecked (the address of the results has the box only then), and the
        // checked one gave an empty page. Without a keyword (the first visit of the page) there is nothing to say.
        $userSearch = (string) $this->getState('query.searchuser') !== ''
            && ($this->config->pubProfile || !Factory::getApplication()->getIdentity()->guest);

        if ((string) $text !== '' && !$userSearch && ($q < 3 || !$this->getSearchWords())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_SEARCH_ERR_SHORTKEYWORD'), 'error');

            return 0;
        }

        if ($this->total === false) {
            $this->getResults();
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_SEARCH_ERR_NOPOSTS'), 'notice');

            return 0;
        }

        return $this->total;
    }

    /**
     * @return  array|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getResults()
    {
        if ($this->messages !== false) {
            return $this->messages;
        }

        $text = $this->getState('searchwords');
        $q    = \strlen($text);

        // A search needs a word to look for, or a user name which is searched (a guest searches by user name only when the profiles
        // are public, see buildWhere()). The check was on the length of the text in bytes, but the words of one letter are left
        // out: "a b c" or one Chinese character had no word, no condition was made, and every post was found. So was every post for
        // a guest who searched by user name on a forum without public profiles.
        $userSearch = (string) $this->getState('query.searchuser') !== ''
            && ($this->config->pubProfile || !Factory::getApplication()->getIdentity()->guest);

        if (!$userSearch && ($q < 3 || !$this->getSearchWords())) {
            return false;
        }

        // Get results

        $hold = $this->getState('query.show');

        if ($hold == 1) {
            $mode = 'unapproved';
        } elseif ($hold >= 2) {
            $mode = 'deleted';
        } else {
            $mode = 'recent';
        }

        // seeDeleted: the deleted posts of the categories where the user sees them (KunenaAccess::filterSeeDeleted()).
        $params     = [
            'mode'        => $mode,
            'childforums' => $this->getState('query.childforums'),
            'where'       => $this->buildWhere(),
            'orderby'     => $this->buildOrderBy(),
            'starttime'   => -1,
            'seeDeleted'  => true,
        ];

        // The search box of a topic: a topic of another language is open to read, but its posts were not found.
        if ($this->getState('query.ids') || $this->getState('query.topic_id')) {
            $params['language'] = 'all';
        }

        $limitstart                     = $this->getState('list.start');
        $limit                          = $this->getState('list.limit');
        [$this->total, $this->messages] = KunenaMessageHelper::getLatestMessages($this->getState('query.catids'), $limitstart, $limit, $params);

        if ($limit && $this->total <= $limitstart) {
            $this->setState('list.start', max(0, (int) ceil($this->total / $limit) - 1) * $limit);
        }

        $topicids = [];
        $userids  = [];

        foreach ($this->messages as $message) {
            $topicids[$message->thread] = $message->thread;
            $userids[$message->userid]  = $message->userid;

            // The users mentioned in the text are shown as links: loaded with the authors, not one by one.
            foreach (KunenaMessage::getMentionedUserIds((string) $message->message) as $mentioned) {
                $userids[$mentioned] = $mentioned;
            }
        }

        if ($topicids !== []) {
            $topics = KunenaTopicHelper::getTopics($topicids);

            foreach ($topics as $topic) {
                $userids[$topic->first_post_userid] = $topic->first_post_userid;
            }
        }

        KunenaUserHelper::loadUsers($userids);
        KunenaMessageHelper::loadLocation($this->messages);

        if (empty($this->messages)) {
            // The message is printed as html: the words of the search are text in it, whatever the filter of the request let through.
            $this->app->enqueueMessage(
                Text::sprintf('COM_KUNENA_SEARCH_NORESULTS_FOUND', '<strong>' . htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8') . '</strong>'),
                'notice'
            );
        }

        return $this->messages;
    }

    /**
     * The text of a message in which the words are looked for: without the parts which the searcher may not see. A word in
     * [hide] (for the logged-in users) or in [confidential] (for the author and the moderators) must not give a hit to anybody
     * else: the hit would tell him that the word is in the message.
     *
     * @param   DatabaseInterface  $db  The database.
     *
     * @return  string  An SQL expression.
     *
     * @since   Kunena 8.0
     */
    protected function searchedText($db): string
    {
        // The text of [private] is shown to nobody but its author, also not to a global moderator, who sees every other part (his
        // search found the words of the private parts of every user).
        // [hidetext] is [hide] (the button "Hide text" of SCEditor wrote it); "[/hide" of the test below finds it too.
        $tags = $this->me->isModerator() ? 'private' : ($this->me->exists() ? 'confidential|private' : 'hide|hidetext|confidential|private');

        // The innermost blocks (with no tag of these kinds in them) go first, several times: a block in a block of the same
        // tag is taken out completely, like the parser hides it (one pattern up to the first closing tag left the text after
        // an inner block, and the search found it).
        // The database gives up on an expression which takes too many steps, and the whole search with it: one message was enough. So
        // the expressions read a run of characters in one step and never go back in it: MySQL does so in an atomic group, not with x*+.
        $pattern = $db->quote('(?is)\[(' . $tags . ')(?:[\s=](?>[^\]]*))?\](?>(?:[^\[](?>[^\[]*)|\[(?!/?(?:' . $tags . ')\b))*)\[/\1(?>\s*)\]');

        // Each pass reads the whole text (a long post with such a part made the search three times slower): a text gets only the
        // passes which it can need. Every pass takes out all the innermost blocks, and there are not more blocks than opening tags,
        // so after as many passes as the text has opening tags (8 at most, as before) none is left. They are counted without a
        // regular expression; an opening tag of one kind which begins like another ([hidetext], [hide]) is counted once.
        $lower  = 'LOWER(t.message)';
        $counts = [];

        foreach (explode('|', $tags) as $tag) {
            if (!array_filter(explode('|', $tags), static fn (string $other): bool => $other !== $tag && str_starts_with($tag, $other))) {
                $counts[] = '(LENGTH(' . $lower . ') - LENGTH(REPLACE(' . $lower . ', ' . $db->quote('[' . $tag) . ", ''))) DIV " . (\strlen($tag) + 1);
            }
        }

        $opened = implode(' + ', $counts);
        $passes = 'LEAST(GREATEST(' . $opened . ', 1), 8)';
        $level  = 't.message';
        $cases  = [];

        for ($pass = 1; $pass <= 8; $pass++) {
            $level   = 'REGEXP_REPLACE(' . $level . ', ' . $pattern . ', ' . $db->quote("\x01") . ')';
            $cases[] = $pass < 8 ? 'WHEN ' . $pass . ' THEN ' . $level : 'ELSE ' . $level;
        }

        $stripped = 'CASE ' . $passes . ' ' . implode(' ', $cases) . ' END';

        // A closing tag which is left behind a block (the mark in its place): all between them goes, as in KunenaParser::removeBlocks().
        // The closing tags get a mark too, so that the last one is found without a way back from the end of the text for each block.
        $close    = $db->quote('(?i)\[/(?:' . $tags . ')(?>\s*)\]');
        $stripped = 'REGEXP_REPLACE(' . $stripped . ', ' . $close . ', ' . $db->quote("\x02") . ')';
        $rest     = $db->quote('\x01(?>(?:(?>[^\x02]*)\x02)+)');
        $stripped = 'REGEXP_REPLACE(' . $stripped . ', ' . $rest . ", '')";

        // A block which is still open (never closed, or crossed with another block) is hidden on the page up to the end of the text.
        $open     = $db->quote('(?is)\[(?:' . $tags . ')(?:[\s=](?>[^\]]*))?\](?>.*)');
        $stripped = 'REGEXP_REPLACE(' . $stripped . ', ' . $open . ", '')";

        // The regular expression runs for the messages with such a part only: with an opening tag, whether it is closed or not (the
        // messages with a closing tag only were looked at, and the search found the words of a block without one).
        // A text with more tags or marks than anybody writes, or longer than a message may be, is not searched: the expressions look
        // from each tag to the end of the text for its partner.
        $marks  = '(LENGTH(t.message) - LENGTH(REPLACE(REPLACE(t.message, ' . $db->quote("\x01") . ", ''), " . $db->quote("\x02") . ", '')))";
        $long   = 'LENGTH(t.message) > ' . KunenaMessage::MAX_LENGTH . " OR LENGTH(t.message) - LENGTH(REPLACE(t.message, '[', '')) > " . self::MAX_BRACKETS;
        $tooFar = "{$opened} + {$marks} > " . self::MAX_HIDDEN_PARTS . " OR {$long}";
        $text   = "CASE WHEN t.message LIKE '%[hide%' OR t.message LIKE '%[confidential%' OR t.message LIKE '%[private%'"
            . " THEN CASE WHEN {$tooFar} THEN '' ELSE {$stripped} END ELSE t.message END";

        // The author sees his own confidential parts.
        if ($this->me->exists()) {
            $text = 'CASE WHEN m.userid = ' . (int) $this->me->userid . " THEN t.message ELSE {$text} END";
        }

        // The addresses and the names of the images and the files which are hidden from the guests: a guest found them letter by letter.
        $media = array_filter([
            $this->config->showImgForGuest ? '' : 'img',
            $this->config->showFileForGuest ? '' : 'file',
            $this->config->showImgForGuest && $this->config->showFileForGuest ? '' : 'attachment',
        ]);

        if (!$this->me->exists() && $media) {
            $like   = implode(' OR ', array_map(static fn (string $tag): string => "t.message LIKE '%[/{$tag}%'", $media));
            $hidden = $text;

            // Up to the closing tag, or to the end of the text without one: so no part of the text is read twice.
            foreach ($media as $tag) {
                $pattern = $db->quote("(?i)\\[{$tag}\\b(?>(?:[^\\[](?>[^\\[]*)|\\[(?!/{$tag}(?>\\s*)\\]))*)(?:\\[/{$tag}(?>\\s*)\\]|\\z)");
                $hidden  = "REGEXP_REPLACE({$hidden}, {$pattern}, ' ')";
            }

            $text = "CASE WHEN {$like} THEN (CASE WHEN {$long} THEN '' ELSE {$hidden} END) ELSE {$text} END";
        }

        return $text;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function buildWhere()
    {
        $db           = $this->getDatabase();
        $querystrings = [];
        $text         = $this->searchedText($db);

        foreach ($this->getSearchWords() as $searchword) {
            $searchword = StringHelper::trim($searchword);

            if (empty($searchword)) {
                continue;
            }

            $not      = '';
            $operator = ' OR ';

            if (str_starts_with($searchword, '-') && \strlen($searchword) > 1) {
                $not        = 'NOT';
                $operator   = 'AND';
                $searchword = StringHelper::substr($searchword, 1);
            }

            // Escape the searchword for use in SQL (a % or an _ in the word is that character, not a wildcard of LIKE). The backslash is the
            // escape character of LIKE too: Joomla\CMS was searched as JoomlaCMS, and not found.
            $escapedSearchword = $db->escape(str_replace('\\', '\\\\', $searchword), true);

            // The title which the lists show is the one of the topic: a moderator who renames a topic leaves the subjects of its posts as they are, and
            // the topic was not found by its new title.
            $title = "m.subject {$not} LIKE '%{$escapedSearchword}%' {$operator} m.id {$not} IN "
                . "(SELECT tt.first_post_id FROM #__kunena_topics AS tt WHERE tt.moved_id = 0 AND tt.subject LIKE '%{$escapedSearchword}%')";

            $querystrings[] = $this->getState('query.titleonly') ? "({$title})" : "({$text} {$not} LIKE '%{$escapedSearchword}%' {$operator} {$title})";
        }

        // A guest gets no reply of a category which hides the replies from guests (the topic, the feeds and the quotes hide them): its
        // text was searched and the reply counted, with the teaser in place of its text, so a guest learnt which words were in it.
        if (!$this->me->exists()) {
            $teasers = [];

            foreach (KunenaCategoryHelper::getCategories() as $category) {
                if ($category->hidesRepliesForGuests()) {
                    $teasers[] = (int) $category->id;
                }
            }

            // The first post is the one of the topic, as everywhere else: after a merge a reply can be without a parent, after a split the
            // first post can have one.
            if ($teasers !== []) {
                $querystrings[] = '(m.catid NOT IN (' . implode(',', $teasers) . ') OR m.id IN (SELECT first_post_id FROM #__kunena_topics))';
            }
        }

        if ((!$this->config->pubProfile && !Factory::getApplication()->getIdentity()->guest) || $this->config->pubProfile) {
            // User searching
            $username = $this->getState('query.searchuser');

            if ($username) {
                // Escape the username for use in SQL
                $escapedUsername = $db->escape(str_replace('\\', '\\\\', $username), true);

                // The messages of the account, and of guests who signed with that name; not the ones of a guest who signed with the
                // name of somebody else (see KunenaSearchUserFilter, Kunena 7.1).
                $like           = $this->getState('query.exactname') == '1' ? "'" . $escapedUsername . "'" : "'%" . $escapedUsername . "%'";
                // The accounts by the name which the forum shows of them: a search by a login name (or a real name) which the forum
                // keeps for itself found the messages of its member, and so told which member has that name.
                $accounts       = KunenaUserName::getSearchCondition($username, 'su', $this->getState('query.exactname') == '1');
                $querystrings[] = KunenaSearchUserFilter::condition($like, 0, '#__', $accounts);
            }
        }

        $time         = 0;
        $searchatdate = $this->getState('query.searchatdate');

        // Today is a date too (the field is empty when no date is chosen): it gave the posts of the default period, the last year.
        if (empty($searchatdate)) {
            switch ($this->getState('query.searchdate')) {
                case 'lastvisit':
                    $time = KunenaFactory::GetSession()->lasttime;
                    break;
                case 'all':
                    break;
                case '1':
                case '7':
                case '14':
                case '30':
                case '90':
                case '180':
                case '365':
                    $time = time() - 86400 * \intval($this->getState('query.searchdate'));
                    break;
                default:
                    $time = time() - 86400 * 365;
            }

            if ($time) {
                if ($this->getState('query.beforeafter') == 'after') {
                    $querystrings[] = "m.time > " . $db->quote($time);
                } else {
                    $querystrings[] = "m.time <= " . $db->quote($time);
                }
            }
        } else {
            // The day in the time zone of the user (as the dates of the posts are shown to him), the whole day: the start was midnight
            // in UTC and the end in the time zone of PHP, and the first and the last second were left out.
            // To the start of the next day: the day on which the clock changes has 23 or 25 hours, not 24.
            $day            = Factory::getDate($searchatdate, Factory::getApplication()->getIdentity()->getTimezone());
            $time_start_day = $day->toUnix();
            $time_end_day   = $day->modify('+1 day')->toUnix();

            $querystrings[] = " m.time >= " . $db->quote($time_start_day) . " AND m.time < " . $db->quote($time_end_day);
        }

        // Search inside one topic: the messages of a topic have its id in the thread column.
        $topic_id = $this->getState('query.topic_id');

        if ($topic_id) {
            $querystrings[] = "m.thread = " . $db->quote($topic_id);
        }

        // The search box of a topic sends the topic id in ids[].
        $topic_ids = array_filter(ArrayHelper::toInteger((array) $this->getState('query.ids', [])));

        if ($topic_ids !== []) {
            $querystrings[] = 'm.thread IN (' . implode(',', $topic_ids) . ')';
        }

        return implode(' AND ', $querystrings);
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getSearchWords()
    {
        // Accept individual words and quoted strings
        // A phrase in single quotes begins and ends at the border of a word: an apostrophe in a word (l'été, don't) opened a phrase,
        // and the words "don", "t won" and "t" were searched for instead of the two words don't and won't.
        // A phrase with a minus before it (-"two words") is left out of the results as a word with one: the minus was dropped, and the phrase
        // was looked for.
        $splitPattern = '/[\s,]*(?<![^\s,])(-"[^"]+)"[\s,]*|[\s,]*(?<![^\s,])\'([^\']+)\'(?![^\s,])[\s,]*|[\s,]*("[^"]+)"[\s,]*|[\s,]+/u';
        // Not more text than a search needs: every word is a condition of the query (several scans of the text of every post),
        // and a request with thousands of words kept the database busy for all the visitors, without an account.
        $text        = StringHelper::substr((string) $this->getState('searchwords'), 0, self::MAX_SEARCH_LENGTH);
        $searchwords = preg_split($splitPattern, $text, 0, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE);

        return self::limitWords(array_map(static fn (string $word): string => match (true) {
            str_starts_with($word, '-"') => '-' . substr($word, 2),
            // A minus in the quotes is part of the text ("-5 degrees"): it left out the posts with the rest of the phrase.
            str_starts_with($word, '"') => ltrim(substr($word, 1), '- '),
            default                     => $word,
        }, $searchwords ?: []));
    }

    /**
     * The words of a search: without the words of one letter, each word once, and not more than MAX_SEARCH_WORDS of them.
     *
     * @param   string[]  $words  The words and phrases of the search.
     *
     * @return  string[]
     *
     * @since   Kunena 8.0
     */
    public static function limitWords(array $words): array
    {
        $result = [];

        foreach ($words as $word) {
            // A phrase of spaces only is no word: it has no condition, and every post was found.
            $word = StringHelper::trim((string) $word);

            // Do not accept one letter strings, also not with the minus which leaves a word out: "-a" left out nearly every post.
            if (StringHelper::strlen(ltrim($word, '-')) > 1 && !isset($result[StringHelper::strtolower($word)])) {
                $result[StringHelper::strtolower($word)] = $word;
            }

            if (\count($result) >= self::MAX_SEARCH_WORDS) {
                break;
            }
        }

        return array_values($result);
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function buildOrderBy()
    {
        if ($this->getState('query.order') == 'dec') {
            $order1 = 'DESC';
        } else {
            $order1 = 'ASC';
        }

        switch ($this->getState('query.sortby')) {
            case 'title':
                $orderby = "m.subject {$order1}, m.time {$order1}";
                break;
            case 'views':
                // The views are counted on the topic: the ones of a message are always 0, and the choice did nothing.
                $orderby = "(SELECT hits FROM #__kunena_topics WHERE id = m.thread) {$order1}, m.time {$order1}";
                break;
            case 'forum':
                $orderby = "m.catid {$order1}, m.time {$order1}";
                break;
            case 'lastpost':
            default:
                $orderby = "m.time {$order1}";
        }

        // Posts of the same moment (an import) had no order of their own: a post could be on two pages of the results, and another on none.
        return $orderby . ", m.id {$order1}";
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getUrlParams()
    {
        // Turn internal state into URL, but ignore default values
        // The defaults are the ones of populateState(): a value of the form which was one of these was left out of the address,
        // and the page of the results read the default of the state instead ("Search in subcategories" unchecked gave 1, "last
        // year" gave the period of the settings).
        $defaults = [
            'titleonly'    => 0,
            'searchuser'   => '',
            'exactname'    => 0,
            'childforums'  => 1,
            'starteronly'  => 0,
            'replyless'    => 0,
            'replylimit'   => 0,
            'searchdate'   => (string) $this->config->searchTime,
            'beforeafter'  => 'after',
            'sortby'       => 'lastpost',
            'order'        => 'dec',
            'catids'       => '0',
            'show'         => '0',
            'topic_id'     => 0,
            'ids'          => 0,
            'searchatdate' => '',
        ];

        $url_params = '';
        $state      = $this->getState();

        foreach ($state as $param => $value) {
            $paramparts = explode('.', $param);

            if ($paramparts[0] !== 'query') {
                continue;
            }

            $param = $paramparts[1];

            if ($param === 'catids' || $param === 'ids') {
                $value = implode(' ', $value);
            }

            // A list in the request (searchdate[]=x) is no value for the address.
            if (!\is_scalar($value)) {
                continue;
            }

            if ($value != $defaults[$param]) {
                $url_params .= "&$param=" . self::encode((string) $value);
            }
        }

        return $url_params;
    }

    /**
     * A value for getSearchURL(). The text of the address is read, and its query is written decoded, by KunenaRoute and by the router: only the
     * third round is left in the address. Encoded once, a search of "R&D" was one of "R", and "C++" one of "C".
     *
     * @param   string  $value  The value.
     *
     * @since   Kunena 8.0
     */
    private static function encode(string $value): string
    {
        return rawurlencode(rawurlencode(rawurlencode($value)));
    }

    /**
     * @param   string  $view        view
     * @param   string  $searchword  searchword
     * @param   int     $limitstart  limitstart
     * @param   int     $limit       limit
     * @param   string  $params      params
     * @param   bool    $xhtml       xhtml
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getSearchURL($view, $searchword = '', $limitstart = 0, $limit = 0, $params = '', $xhtml = true)
    {
        $config   = KunenaFactory::getConfig();
        $limitstr = "";

        if ($limitstart > 0) {
            $limitstr .= "&limitstart=$limitstart";
        }

        if ($limit > 0 && $limit != $config->messagesPerPageSearch) {
            $limitstr .= "&limit=$limit";
        }

        if ($searchword) {
            $searchword = '&query=' . self::encode((string) $searchword);
        }

        return KunenaRoute::_("index.php?option=com_kunena&view={$view}{$searchword}{$params}{$limitstr}", $xhtml);
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering
     * @param   string|null  $direction
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        // Get search word list
        // The words as they were typed (the layouts escape them), without control characters: the filter for a text took "<" away with what
        // stood behind it, so a search for "I <3 this" or "List<String>" looked for something else, and "<div>" for nothing.
        $value = StringHelper::trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', ' ', (string) $this->app->getInput()->get('query', '', 'raw')));

        if ($value == Text::_('COM_KUNENA_GEN_SEARCH_BOX')) {
            $value = '';
        }

        $this->setState('searchwords', $value);

        $value = Factory::getApplication()->getInput()->getInt('titleonly', 0);
        $this->setState('query.titleonly', $value);

        $value = Factory::getApplication()->getInput()->getString('searchuser', '');
        $this->setState('query.searchuser', rtrim($value));

        $value = Factory::getApplication()->getInput()->getInt('starteronly', 0);
        $this->setState('query.starteronly', $value);

        if ((!$this->config->pubProfile && !Factory::getApplication()->getIdentity()->guest) || $this->config->pubProfile) {
            $value = Factory::getApplication()->getInput()->getInt('exactname', 0);
            $this->setState('query.exactname', $value);
        }

        $value = Factory::getApplication()->getInput()->getInt('replyless', 0);
        $this->setState('query.replyless', $value);

        $value = Factory::getApplication()->getInput()->getInt('replylimit', 0);
        $this->setState('query.replylimit', $value);

        $value = Factory::getApplication()->getInput()->getString('searchdate', $this->config->searchTime);
        $this->setState('query.searchdate', $value);

        $value = Factory::getApplication()->getInput()->getString('searchatdate', null);

        // The date field writes the date in the format of the date picker: it is read here, and a text which is no date is not
        // used (it was the error of the date parser on the page).
        if ($value !== null && trim($value) !== '') {
            $date = KunenaDate::fromPicker($value);

            if ($date === null) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_SEARCH_ERR_DATE'), 'warning');
            }

            $value = $date;
        }

        $this->setState('query.searchatdate', $value);

        $value = Factory::getApplication()->getInput()->getWord('beforeafter', 'after');
        $this->setState('query.beforeafter', $value);

        $value = Factory::getApplication()->getInput()->getWord('sortby', 'lastpost');
        $this->setState('query.sortby', $value);

        $value = Factory::getApplication()->getInput()->getWord('order', 'dec');
        $this->setState('query.order', $value);

        // A box of the form which is not checked is not sent: the form (a POST) without it means "no", an address without it the
        // default.
        $posted = isset($_POST['query']) || isset($_POST['searchword']);
        $value  = Factory::getApplication()->getInput()->getInt('childforums', $posted ? 0 : 1);
        $this->setState('query.childforums', $value);

        $value = Factory::getApplication()->getInput()->getInt('topic_id', 0);
        $this->setState('query.topic_id', $value);

        if (isset($_POST['query']) || isset($_POST['searchword'])) {
            $value = Factory::getApplication()->getInput()->get('catids', [0], 'array');
            $value = ArrayHelper::toInteger($value);
        } else {
            // The ids separated by spaces (the links of the results), or a list (catids[]=3, as the form sends them): explode() of a
            // list was an error page.
            $value = Factory::getApplication()->getInput()->get('catids', '0', 'raw');
            $value = \is_array($value) ? $value : explode(' ', (string) $value);
            $value = ArrayHelper::toInteger($value);
        }

        $this->setState('query.catids', $value);

        if (isset($_POST['searchword'])) {
            $value = Factory::getApplication()->getInput()->get('ids', [0], 'array');
            $value = ArrayHelper::toInteger($value);

            if ($value[0] > 0) {
                $this->setState('query.ids', $value);
            }
        } else {
            // The ids separated by spaces (the address of the results), or a list (ids[]=123, as the search box of a topic sends it).
            // The value was made a number first: a list was 1 (the search of a topic searched the topic 1), and of "12 15" only 12
            // was left.
            $value = Factory::getApplication()->getInput()->get('ids', '0', 'raw');
            $value = \is_array($value) ? $value : explode(' ', (string) $value);
            $value = ArrayHelper::toInteger($value);

            if ($value[0] > 0) {
                $this->setState('query.ids', $value);
            }
        }

        $value = Factory::getApplication()->getInput()->getInt('show', 0);
        $this->setState('query.show', $value);

        $start = max(0, $this->getInt('limitstart', 0));

        $value = $this->getInt('limit', 0);

        if ($value < 1 || $value > 100) {
            $value = $this->config->messagesPerPageSearch;
        }

        $this->setState('list.limit', $value);

        // From the start of a page, as the pagination counts: "Jump to result number" 3 said "1 - 5" above the results 4 to 8.
        $this->setState('list.start', $start - $start % max(1, (int) $value));
    }
}
