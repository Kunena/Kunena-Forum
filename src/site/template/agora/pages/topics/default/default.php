<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Agora
 * @subpackage      Pages.Topics
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Kunena\Forum\Libraries\Factory\KunenaFactory;

// The lists of topics (recent, no replies, sticky, ...). Who is online and the statistics come under the list as on the index of the
// forum, each one with its option of the template ("Who is online under the lists of topics", "Statistics under the lists of
// topics", both Yes by default). The widgets keep their own settings: off in the configuration, they show nothing.
$content = $this->execute('Topic/Listing/Recent')
    ->setLayout('recent');

$this->addBreadcrumb(
    $content->headerText,
    'index.php?option=com_kunena&view=topics&layout=default'
);

$template = KunenaFactory::getTemplate();

echo $content;

$widgets = '';

if ($template->params->get('topicsWhoIsOnline', 1)) {
    $widgets .= $this->subRequest('Widget/WhoIsOnline');
}

if ($template->params->get('topicsStatistics', 1)) {
    $widgets .= $this->subRequest('Widget/Statistics');
}

// In a block of their own for the space above them (lists.scss): the list ends without a margin and the blocks have no top margin,
// so they touched the list. Nothing when both are off or refused (the configuration, the access).
if (trim($widgets) !== '') {
    echo '<div class="agora-topics-widgets">' . $widgets . '</div>';
}
