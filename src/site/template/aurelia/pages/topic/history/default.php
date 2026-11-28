<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Pages.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;

$content = $this->execute('Topic/History');

// Breadcrumb: the categories, the topic, the message and its history.
$parents   = KunenaCategoryHelper::getParents($content->category->id);
$parents[] = $content->category;

foreach ($parents as $parent) {
    $this->addBreadcrumb(
        // The name as text: the breadcrumb escapes it ("Q&A" was "Q&amp;A").
        (string) $parent->name,
        $parent->getUri()
    );
}

$this->addBreadcrumb(
    // The subject as text, as the other pages of the topic: the breadcrumb escapes it.
    (string) $content->topic->subject,
    $content->topic->getUri()
);

$this->addBreadcrumb(
    Text::_('COM_KUNENA_HISTORY'),
    $content->uri
);

echo $content;
