<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Application
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Application\Category\Raw;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Model\CategoryModel;
use StdClass;

/**
 * CategoryDisplay
 *
 * @since   Kunena 6.0
 */
class CategoryDisplay extends KunenaControllerDisplay
{
    /**
     * @var     mixed
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * Return true if layout exists.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function exists()
    {
        return KunenaFactory::getTemplate()->isHmvc();
    }

    /**
     * Prepare the json content with topics list.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function before()
    {
        $this->checkForumIsOpen();

        $response              = [];
        $response['topiclist'] = [];

        $this->me        = KunenaUserHelper::getMyself();
        $document        = Factory::getApplication()->getDocument();
        $model           = new CategoryModel();

        if ($this->me->exists()) {
            $category = $model->getCategory();

            try {
                $category->tryAuthorise('read');
                // The list the moderate page starts with (TopicModerate::getTopicOptions()): the list of the category had the links of moved topics and the ones in
                // the trash, which are refused as a target, and not the topics in another language.
                [, $topics] = KunenaTopicHelper::getLatestTopics($category->id, 0, 30, ['orderby' => 'tt.last_post_time DESC', 'language' => 'all']);
            } catch (Exception $e) {
                // The list stays empty and says why (the list of topics only has the topics of readable categories anyway).
                $topics            = [];
                $response['error'] = $e->getMessage();
                Factory::getApplication()->setHeader('status', (int) $e->getCode() ?: 403, true);
            }

            foreach ($topics as $topic) {
                $item                    = new StdClass();
                $item->id                = $topic->id;
                $item->subject           = $topic->subject;
                $response['topiclist'][] = $item;
            }
        }

        // Set the MIME type and header for JSON output.
        $document->setMimeEncoding('application/json');
        Factory::getApplication()->setHeader(
            'Content-Disposition',
            'attachment; filename=categorydisplayraw.json'
        );
        Factory::getApplication()->sendHeaders();

        // JSON with its content type: the browser does not show it as HTML (psalm.xml, TaintedHtml).
        echo json_encode($response);
    }

    /**
     * Prepare document.
     *
     * @return void
     *
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
    }
}
