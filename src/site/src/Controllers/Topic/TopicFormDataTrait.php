<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers\Topic;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicNewReplies;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use RuntimeException;
use stdClass;

/**
 * What the form asks while a message is written: the template text and the icons of the category, the topics which are like the
 * new one, and the new replies. A part of the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicFormDataTrait
{
    /**
     * Load categorytemplate from the category with given catid
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function categorytemplate()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $catid    = $this->app->getInput()->getInt('catid', 0);

        $category = KunenaCategoryHelper::get($catid);

        // The template is the start of a new topic: only for a category in which the user may write one (not of a category
        // which he may not even see).
        $template = $category->exists() && $category->isAuthorised('topic.create') ? (string) $category->topictemplate : '';

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($template);

        jexit();
    }

    /**
     * Find the topics with a similar subject while a new topic is written (JSON).
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function similar()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $topics = [];
        $params = KunenaFactory::getTemplate()->params;

        if ($params->get('similarTopics', 0)) {
            $subject = $this->app->getInput()->getString('subject', '');

            // The words of the subject, without the very short ones (the, a, is, ...).
            $words = array_unique(array_filter(
                preg_split('/[\s\p{P}]+/u', mb_strtolower($subject), -1, PREG_SPLIT_NO_EMPTY),
                static fn ($word) => mb_strlen($word) >= 3
            ));
            $words = \array_slice($words, 0, 6);

            if ($words) {
                $finder = new KunenaTopicFinder();
                $finder->filterByUserAccess($this->me)
                    ->filterByHold([0])
                    ->filterByMoved(false)
                    ->filterBySimilarSubject($words)
                    ->order('last_post_time', -1)
                    ->limit(30);

                if (KunenaMultilanguage::isEnabled()) {
                    $finder->filterByLanguage(KunenaMultilanguage::getCurrent());
                }

                $found = [];

                foreach ($finder->find() as $topic) {
                    $subjectLower = mb_strtolower($topic->subject);
                    $matches      = 0;

                    foreach ($words as $word) {
                        if (mb_strpos($subjectLower, $word) !== false) {
                            $matches++;
                        }
                    }

                    $found[] = ['matches' => $matches, 'time' => $topic->last_post_time, 'topic' => $topic];
                }

                // The most similar first, the most recent first when they are equal.
                usort($found, static fn ($a, $b) => [$b['matches'], $b['time']] <=> [$a['matches'], $a['time']]);

                foreach (\array_slice($found, 0, (int) $params->get('similarTopicsLimit', 5)) as $item) {
                    $topic    = $item['topic'];
                    // The address is not escaped for HTML: the script puts it in the link as it is (&amp; broke it without SEF addresses).
                    $topics[] = [
                        'id'       => (int) $topic->id,
                        'subject'  => $topic->subject,
                        'url'      => $topic->getUrl(null, false),
                        'category' => $topic->getCategory()->name,
                        'replies'  => max(0, (int) $topic->posts - 1),
                    ];
                }
            }
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($topics);

        jexit();
    }

    /**
     * The new replies of a topic since the last message which the page shows (asked in the background by the topic page):
     * {count, url}, the url of the first new reply. Only a topic which the user may read; the template option of the background
     * reload must be on.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function newreplies()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $topic = KunenaTopicHelper::get($this->app->getInput()->getInt('id', 0));

        if (!$topic->exists() || !$topic->isAuthorised('read') || !KunenaFactory::getTemplate()->params->get('ajaxTopicList', 1)) {
            throw new RuntimeException(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        $new      = KunenaTopicNewReplies::find((int) $topic->id, $this->app->getInput()->getInt('after', 0), (int) $this->me->userid);
        $response = ['count' => $new['count'], 'url' => ''];

        if ($new['first']) {
            $response['url'] = KunenaMessageHelper::get($new['first'])->getUrl($topic->getCategory(), false);
        }

        header('Content-type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($response);

        jexit();
    }

    /**
     * Returns the topic icons set corresponding at the category selected
     *
     @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.3
     */
    public function topicicons()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $catid = $this->app->getInput()->getInt('catid', 0);

        $category        = KunenaCategoryHelper::get($catid);
        $categoryIconset = (string) $category->iconset;

        // The name of the set becomes a part of the path of a file: it is the name of one folder (as where the icon of a topic
        // is checked), anything else ("../..", a path) is the default set.
        if ($categoryIconset !== '' && preg_match('/^[\w\-]+$/D', $categoryIconset) !== 1) {
            $categoryIconset = 'default';
        }

        if (empty($categoryIconset)) {
            // A category without a set of icons has no icons: an empty list, and nothing more to do.
            if (ob_get_length()) {
                ob_end_clean();
            }

            echo json_encode([]);

            jexit();
        }

        $topicIcons = [];

        $template = KunenaFactory::getTemplate();

        // The titles of the icons are in the language files of the templates, which a task does not load.
        $template->loadLanguage();

        /**
         * A file in the folder of Joomla, not an address; the name of the set is checked above (for the taint analysis of Psalm).
         * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
         * @psalm-taint-escape url_component
         * @psalm-taint-escape url_path
         */
        $xmlfile = JPATH_ROOT . '/media/kunena/topic_icons/' . $categoryIconset . '/topicicons.xml';

        if (is_file($xmlfile)) {
            $xml = simplexml_load_string((string) file_get_contents($xmlfile));

            foreach ($xml->icons as $icons) {
                $type   = (string) $icons->attributes()->type;
                $width  = (int) $icons->attributes()->width;
                $height = (int) $icons->attributes()->height;

                foreach ($icons->icon as $icon) {
                    $attributes = $icon->attributes();
                    $icon       = new stdClass();
                    $icon->id   = (int) $attributes->id;
                    $icon->type = (string) $attributes->type ? (string) $attributes->type : $type;
                    $icon->name = (string) $attributes->name;

                    $icon->published = (int) $attributes->published;

                    // The same icons as on the loading of the form: the published icons of the users.
                    if (!$icon->published || $icon->type !== 'user') {
                        continue;
                    }

                    $icon->iconset   = $categoryIconset;
                    $icon->title     = (string) $attributes->title;
                    $icon->label     = Text::_($icon->title);
                    $icon->fa        = (string) $attributes->fa;
                    $icon->svg       = (string) KunenaSvgIcons::loadsvg((string) $attributes->svg, 'usertopicIcons', $categoryIconset);
                    $icon->filename  = (string) $attributes->src;
                    $icon->width     = (int) $attributes->width ? (int) $attributes->width : $width;
                    $icon->height    = (int) $attributes->height ? (int) $attributes->height : $height;
                    $icon->path      = Uri::root() . 'media/kunena/topic_icons/' . $categoryIconset . '/' . $icon->filename;
                    $icon->relpath   = $template->getTopicIconPath("{$icon->filename}", false);
                    $topicIcons[]    = $icon;
                }
            }
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($topicIcons);

        jexit();
    }
}
