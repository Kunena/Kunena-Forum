<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Layout.widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Layout\Widget;

\defined('_JEXEC') or die;

use Kunena\Forum\Libraries\Layout\KunenaLayout;

/**
 * KunenaLayoutTopicEditEditor
 *
 * @since  Kunena 6.1
 */
class WidgetRating extends KunenaLayout
{
    public mixed $config = null;

    /**
     * The number of reviews, when the caller has it; else getReviewCount() asks the topic.
     *
     * @var mixed
     */
    public mixed $reviewCount = null;

    public mixed $category = null;

    public mixed $topic = null;

    /**
     * The number of reviews of the topic, asked only when the stars are shown: the rows gave it to the widget, and each row of a
     * list asked the database for it (one query for each topic) also when the ratings are off and the widget shows nothing.
     *
     * @return  int
     *
     * @since   Kunena 8.0
     */
    public function getReviewCount(): int
    {
        if ($this->reviewCount === null) {
            $this->reviewCount = $this->topic ? $this->topic->getReviewCount() : 0;
        }

        return (int) $this->reviewCount;
    }
}
